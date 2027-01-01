<?php

namespace App\Services\Course;

use App\Enums\Course\AssessmentKind;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * University class results from the marks scheme: each part scaled to its weight, the sessional subtotal (the
 * activity categories) and the total.
 *
 * Online quizzes: every published quiz counts, with the student's best submitted attempt or 0 if not taken.
 *
 * Activity categories: an activity counts for a student once it is graded, or once its due time passed without
 * work handed in (0). Work handed in but not graded yet (or sent back to redo) doesn't count and is reported as pending. Exams count
 * once marks are entered.
 */
class CourseResults
{
    /**
     * The university's sessional marks.
     */
    private const SESSIONAL = 25;

    /**
     * The university scheme: Sessional 25 (split equally over the course's activity types and, if it has any,
     * its online quizzes), Midterm 35, Final 40.
     */
    public function useUniversityScheme(Course $course, float $midtermOutOf = 50, float $finalOutOf = 120): void
    {
        $types = $course->activities()->where('is_published', true)->pluck('activity_type')
            ->map(fn (string $type): string => trim($type))
            ->unique(CourseActivity::typeKey(...))
            ->values();
        $hasOnlineQuizzes = $course->quizzes()->where('is_published', true)->exists();
        $types = $types->isEmpty() && ! $hasOnlineQuizzes ? collect(['Assignment', 'Quiz']) : $types;
        // Online quizzes are one more sessional category.
        $categories = $types->map(fn (string $type): array => [AssessmentKind::Activities, $type])
            ->when($hasOnlineQuizzes, fn (Collection $categories): Collection => $categories->push([AssessmentKind::OnlineQuizzes, null]))
            ->values();
        $share = round(25 / $categories->count(), 2);

        DB::transaction(function () use ($course, $categories, $share, $midtermOutOf, $finalOutOf): void {
            $order = 0;

            foreach ($categories as $index => [$kind, $type]) {
                $part = $course->assessments()->make([
                    'name' => $type === null ? 'Online quizzes' : mb_substr(str($type)->plural()->toString(), 0, CourseAssessment::NAME_MAX),
                    // The last share takes the rounding, so the parts add up to 25.
                    'weight' => $index === $categories->count() - 1 ? round(25 - $share * ($categories->count() - 1), 2) : $share,
                    'activity_type' => $type,
                    'sort_order' => ++$order,
                ]);
                $part->kind = $kind;
                $part->save();
            }

            foreach ([['Midterm', 35, $midtermOutOf], ['Final', 40, $finalOutOf]] as [$name, $weight, $outOf]) {
                $part = $course->assessments()->make(['name' => $name, 'weight' => $weight, 'out_of' => $outOf, 'sort_order' => ++$order]);
                $part->kind = AssessmentKind::Exam;
                $part->save();
            }
        });
    }

    /**
     * The scheme a marks import adds when the course has none: Sessional 25 as Quizzes 50% (best 5), Labs 25%
     * and Assignments 25%, Midterm 35, Final 40.
     */
    public function useQuizzesAndLabsScheme(Course $course): void
    {
        $parts = [
            ['kind' => AssessmentKind::Activities, 'name' => 'Quizzes', 'weight' => 12.5, 'activity_type' => 'Quiz', 'count_best' => 5],
            ['kind' => AssessmentKind::Activities, 'name' => 'Labs', 'weight' => 6.25, 'activity_type' => 'Lab'],
            ['kind' => AssessmentKind::Activities, 'name' => 'Assignments', 'weight' => 6.25, 'activity_type' => 'Assignment'],
            ['kind' => AssessmentKind::Exam, 'name' => 'Midterm', 'weight' => 35, 'out_of' => 50],
            ['kind' => AssessmentKind::Exam, 'name' => 'Final', 'weight' => 40, 'out_of' => 120],
        ];

        foreach ($parts as $order => $attributes) {
            $course->assessments()->make()->forceFill($attributes + ['sort_order' => $order + 1])->save();
        }
    }

    /**
     * Shows students every mark hidden since it was imported, and their result.
     */
    public function showToStudents(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $course->activities()->where('marks_hidden', true)->update(['marks_hidden' => false]);
            $course->assessments()->where('marks_hidden', true)->update(['marks_hidden' => false]);
            $course->forceFill(['results_visible' => true])->save();
        });
    }

    /**
     * Hides every mark from students again: each graded activity and exam, and their result.
     */
    public function hideFromStudents(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $course->activities()->whereHas('submissions', fn ($query) => $query->whereNotNull('graded_at'))->update(['marks_hidden' => true]);
            $course->assessments()->whereHas('examMarks')->update(['marks_hidden' => true]);
            $course->forceFill(['results_visible' => false])->save();
        });
    }

    /**
     * Whether students can see any mark: their result, or the marks of a graded activity.
     */
    public function studentsSeeMarks(Course $course): bool
    {
        return $course->results_visible
            || $course->activities()->where('marks_hidden', false)->whereHas('submissions', fn ($query) => $query->whereNotNull('graded_at'))->exists();
    }

    /**
     * Names of the activities and exams whose marks students can't see yet.
     *
     * @return list<string>
     */
    public function hiddenMarks(Course $course): array
    {
        return $course->activities()->where('marks_hidden', true)->pluck('title')
            ->concat($course->assessments()->where('marks_hidden', true)->pluck('name'))->all();
    }

    /**
     * Activities with marks that are left out of the result: no part counts their type, or they are still a draft.
     *
     * @param  Collection<int, CourseAssessment>  $assessments
     * @return Collection<int, CourseActivity>
     */
    public function uncountedActivities(Course $course, Collection $assessments): Collection
    {
        $types = $assessments->where('kind', AssessmentKind::Activities)->flatMap(fn (CourseAssessment $part): array => $part->activityTypes())->all();

        return $course->activities()->whereHas('submissions', fn ($query) => $query->whereNotNull('graded_at'))->get()
            ->reject(fn (CourseActivity $activity): bool => $activity->is_published && in_array(CourseActivity::typeKey($activity->activity_type), $types, true))
            ->values();
    }

    /**
     * Two ways to share the current sessional weight among the sessional categories: equally, or by how many
     * items each has (counting only the best N where set). Rounded to 2 places; the last part takes the rounding.
     *
     * @return array{equal: array<int, float>, by_count: array<int, float>, items: array<int, int>, total: float}|null
     */
    public function suggestedWeights(Course $course): ?array
    {
        $categories = $course->assessments()->get()->reject(fn (CourseAssessment $part): bool => $part->isExam())->values();

        if ($categories->count() < 2) {
            return null;
        }

        $total = round((float) $categories->sum('weight'), 2);
        $counts = $this->itemCounts($course, $categories);
        $items = $categories->mapWithKeys(fn (CourseAssessment $part): array => [$part->id => $part->count_best ? min($counts[$part->id], $part->count_best) : $counts[$part->id]]);

        return [
            'equal' => self::share($total, $categories->mapWithKeys(fn (CourseAssessment $part): array => [$part->id => 1])->all()),
            'by_count' => $items->sum() > 0 ? self::share($total, $items->all()) : [],
            'items' => $items->all(),
            'total' => $total,
        ];
    }

    /**
     * The activity types each part counts. A type counts in one part only, so nothing counts twice: when several parts
     * name it ("Assignment" and "Lab, Assignments"), the one with the fewest types gets it, then the first.
     *
     * @param  Collection<int, CourseAssessment>  $assessments
     * @return array<int, list<string>> part id => CourseActivity::typeKey() of each type
     */
    public static function countedTypes(Collection $assessments): array
    {
        $taken = [];

        return $assessments->where('kind', AssessmentKind::Activities)
            ->sortBy(fn (CourseAssessment $part): int => count($part->activityTypes()))
            ->mapWithKeys(function (CourseAssessment $part) use (&$taken): array {
                $types = array_values(array_diff($part->activityTypes(), $taken));
                $taken = [...$taken, ...$types];

                return [$part->id => $types];
            })->all();
    }

    /**
     * How many published activities (or online quizzes) each sessional part has.
     *
     * @param  Collection<int, CourseAssessment>  $assessments
     * @return array<int, int>
     */
    public function itemCounts(Course $course, Collection $assessments): array
    {
        $activityTypes = $course->activities()->where('is_published', true)->pluck('activity_type')
            ->map(CourseActivity::typeKey(...))->countBy();
        $quizCount = $course->quizzes()->where('is_published', true)->count();
        $countedTypes = self::countedTypes($assessments);

        return $assessments->filter->isSessional()->mapWithKeys(fn (CourseAssessment $part): array => [
            $part->id => $part->kind === AssessmentKind::OnlineQuizzes ? $quizCount : (int) $activityTypes->only($countedTypes[$part->id])->sum(),
        ])->all();
    }

    /**
     * Shares the sessional total among its parts by percentages (adding up to 100): 25% of 25 is 6.25.
     *
     * @param  array<int, float>  $percentages  part id => percentage
     * @param  array<int|string, int|string|null>  $best  part id => count only the best N (null counts all); parts not given keep theirs
     */
    public function shareSessional(Course $course, float $total, array $percentages, array $best = []): void
    {
        $parts = $course->assessments()->get()->filter->isSessional();
        $lastId = collect($percentages)->filter(fn (float $percentage): bool => $percentage > 0)->keys()->last();
        $given = 0.0;

        DB::transaction(function () use ($parts, $total, $percentages, $best, $lastId, &$given): void {
            foreach ($parts as $part) {
                $part->weight = $part->id === $lastId ? round($total - $given, 2) : round($total * ($percentages[$part->id] ?? 0) / 100, 2);
                $given += (float) $part->weight;

                if (array_key_exists($part->id, $best)) {
                    $part->count_best = $best[$part->id] === null ? null : (int) $best[$part->id];
                }

                $part->save();
            }
        });
    }

    /**
     * Each sessional part's percentage of the sessional total, to 1 decimal place and adding up to 100.
     *
     * @param  Collection<int, CourseAssessment>  $assessments
     * @return array<int, float>
     */
    public static function sessionalPercentages(Collection $assessments): array
    {
        $parts = $assessments->filter->isSessional();

        return self::percentagesOf($parts->mapWithKeys(fn (CourseAssessment $part): array => [$part->id => (float) $part->weight])->all());
    }

    /**
     * @param  array<int, float>  $weights
     * @return array<int, float>
     */
    public static function percentagesOf(array $weights): array
    {
        $total = array_sum($weights);

        if ($total <= 0) {
            return array_map(fn (): float => 0.0, $weights);
        }

        $percentages = array_map(fn (float $weight): float => round($weight / $total * 100, 1), $weights);
        $lastId = array_key_last(array_filter($weights));
        $percentages[$lastId] = round($percentages[$lastId] + 100 - array_sum($percentages), 1);

        return $percentages;
    }

    /**
     * A new sessional part: the first one gets the whole sessional (25, or what the exams leave), later ones start
     * at 0% until the instructor shares the sessional again.
     */
    public function addSessionalPart(Course $course, CourseAssessment $part): void
    {
        $assessments = $course->assessments()->get();

        $part->weight = $assessments->contains(fn (CourseAssessment $other): bool => $other->isSessional())
            ? 0
            : max(0, min(self::SESSIONAL, 100 - (float) $assessments->sum('weight')));
        $part->sort_order = (int) $assessments->max('sort_order') + 1;
        $part->save();
    }

    /**
     * Removes a part. The sessional keeps its total: the other sessional parts share it in the same proportions.
     */
    public function removePart(Course $course, CourseAssessment $part): void
    {
        DB::transaction(function () use ($course, $part): void {
            $total = (float) $course->assessments()->get()->filter->isSessional()->sum('weight');
            $part->delete();
            $others = $course->assessments()->get()->filter->isSessional();

            if (! $part->isSessional() || $others->isEmpty()) {
                return;
            }

            $left = (float) $others->sum('weight');
            $this->shareSessional($course, $total, $others->mapWithKeys(fn (CourseAssessment $other): array => [
                $other->id => $left > 0 ? (float) $other->weight / $left * 100 : 100 / $others->count(),
            ])->all());
        });
    }

    /**
     * Makes activities of this type count in a sessional part (an existing one, or a new one named after the type).
     */
    public function countType(Course $course, string $type, ?CourseAssessment $part): CourseAssessment
    {
        if ($part !== null) {
            $part->update(['activity_type' => $part->activity_type.', '.$type]);

            return $part;
        }

        $part = $course->assessments()->make(['name' => mb_substr(str($type)->plural()->toString(), 0, CourseAssessment::NAME_MAX), 'activity_type' => $type]);
        $part->kind = AssessmentKind::Activities;
        $this->addSessionalPart($course, $part);

        return $part;
    }

    /**
     * @param  array<int, int>  $parts  id => how many shares
     * @return array<int, float>
     */
    private static function share(float $total, array $parts): array
    {
        $shares = array_sum($parts);
        $weights = [];
        $given = 0.0;
        $lastId = array_key_last($parts);

        foreach ($parts as $id => $count) {
            $weights[$id] = $id === $lastId ? round($total - $given, 2) : round($total * $count / $shares, 2);
            $given += $weights[$id];
        }

        return $weights;
    }

    /**
     * @return array{
     *     assessments: Collection<int, CourseAssessment>,
     *     weight: float,
     *     sessionalWeight: float,
     *     rows: list<array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}>, sessional: float|null, total: float|null}>
     * }
     */
    public function sheet(Course $course): array
    {
        $assessments = $course->assessments()->get();
        $entries = $course->rosterEntries()->get();

        return [
            'assessments' => $assessments,
            'weight' => (float) $assessments->sum('weight'),
            'sessionalWeight' => (float) $assessments->filter->isSessional()->sum('weight'),
            'rows' => $this->rows($course, $assessments, $entries),
        ];
    }

    /**
     * The student's own result (without marks still hidden), or null when they are not on the roster.
     *
     * @return array{assessments: Collection<int, CourseAssessment>, weight: float, sessionalWeight: float, row: array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}>, sessional: float|null, total: float|null}}|null
     */
    public function forStudent(Course $course, User $user): ?array
    {
        $entry = $course->rosterEntries()->where('user_id', $user->getKey())->first();

        return $entry === null ? null : $this->forEntry($course, $entry, true);
    }

    /**
     * One student's result, or null while there is no marks scheme.
     *
     * @return array{assessments: Collection<int, CourseAssessment>, weight: float, sessionalWeight: float, row: array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}>, sessional: float|null, total: float|null}}|null
     */
    public function forEntry(Course $course, CourseRosterEntry $entry, bool $forStudent = false): ?array
    {
        $assessments = $course->assessments()->get();

        if ($assessments->isEmpty()) {
            return null;
        }

        return [
            'assessments' => $assessments,
            'weight' => (float) $assessments->sum('weight'),
            'sessionalWeight' => (float) $assessments->filter->isSessional()->sum('weight'),
            'row' => $this->rows($course, $assessments, $entry->newCollection([$entry]), $forStudent)[0],
        ];
    }

    /**
     * Saves an exam's marks (blank removes a student's marks; dropped students keep theirs as they are).
     *
     * @param  array<int|string, string|int|float|null>  $marks  roster entry id => obtained
     * @param  array<int|string, mixed>  $absent  roster entry id => ticked as absent (counts as 0)
     * @param  array<int|string, array<string, float>>  $breakdowns  roster entry id => CLO => obtained
     * @param  array<int|string, string|null>  $notes  roster entry id => why they were absent
     */
    public function recordExam(CourseAssessment $exam, array $marks, array $absent = [], array $breakdowns = [], array $notes = []): int
    {
        $entryIds = CourseRosterEntry::query()->where('course_id', $exam->course_id)->whereNull('dropped_on')->pluck('id')->all();
        $now = now();
        $rows = [];
        $blank = [];

        foreach ($entryIds as $entryId) {
            // A mark typed for a student still ticked as absent counts.
            $isAbsent = ! empty($absent[$entryId]) && (float) ($marks[$entryId] ?? 0) === 0.0;
            $value = $isAbsent ? 0 : ($marks[$entryId] ?? null);

            if ($value === null || $value === '') {
                $blank[] = $entryId;

                continue;
            }

            $rows[] = [
                'course_assessment_id' => $exam->id,
                'course_roster_entry_id' => $entryId,
                'obtained' => round((float) $value, 2),
                'is_absent' => $isAbsent,
                'absence_note' => $isAbsent ? ($notes[$entryId] ?? null) : null,
                'breakdown' => ! $isAbsent && isset($breakdowns[$entryId]) ? json_encode($breakdowns[$entryId]) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($exam, $rows, $blank): void {
            $exam->examMarks()->whereIn('course_roster_entry_id', $blank)->delete();
            CourseExamMark::query()->upsert($rows, ['course_assessment_id', 'course_roster_entry_id'], ['obtained', 'is_absent', 'absence_note', 'breakdown', 'updated_at']);
        });

        return count($rows);
    }

    /**
     * The result sheet as CSV rows: the class details, then Sr No, Roll No, Name, each part with its weight,
     * Sessional and Total.
     *
     * @return list<list<string|int>>
     */
    public function csvRows(Course $course): array
    {
        $sheet = $this->sheet($course);
        $details = $course->classSheetDetails();
        $rows = array_map(fn (string $label, string $value): array => [$label, $value], array_keys($details), $details);
        $hasSessional = $sheet['sessionalWeight'] > 0;
        $rows[] = [];
        $rows[] = array_merge(
            ['Sr No', 'Roll No', 'Name'],
            $sheet['assessments']->map(fn (CourseAssessment $part): string => $part->name.' ('.CourseAssessment::number((float) $part->weight).')')->all(),
            $hasSessional ? ['Sessional ('.CourseAssessment::number($sheet['sessionalWeight']).')'] : [],
            ['Total ('.CourseAssessment::number($sheet['weight']).')'],
        );

        foreach ($sheet['rows'] as $index => $row) {
            $rows[] = array_merge(
                [$index + 1, $row['entry']->roll_number, $row['entry']->name],
                $sheet['assessments']->map(fn (CourseAssessment $part): string => self::score($row['parts'][$part->id]['score']))->all(),
                $hasSessional ? [self::score($row['sessional'])] : [],
                [$row['entry']->isDropped() ? 'Dropped' : self::score($row['total'])],
            );
        }

        return array_map(fn (array $row): array => array_map(CourseAttendance::safeCell(...), $row), $rows);
    }

    public static function score(?float $score): string
    {
        return $score === null ? '' : CourseAssessment::number($score);
    }

    /**
     * @param  Collection<int, CourseAssessment>  $assessments
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return list<array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}>, sessional: float|null, total: float|null}>
     */
    private function rows(Course $course, Collection $assessments, Collection $entries, bool $forStudent = false): array
    {
        $countedTypes = self::countedTypes($assessments);
        $types = array_merge(...array_values($countedTypes));
        $activities = $course->activities()
            ->where('is_published', true)
            ->when($forStudent, fn ($query) => $query->where('marks_hidden', false))
            ->get()
            ->filter(fn (CourseActivity $activity): bool => in_array(CourseActivity::typeKey($activity->activity_type), $types, true))
            ->groupBy(fn (CourseActivity $activity): string => CourseActivity::typeKey($activity->activity_type))
            ->toBase();
        // Marks belong to the roster row (also for students who never joined), or to the linked member.
        $entryByUser = $entries->whereNotNull('user_id')->pluck('id', 'user_id');
        $submissions = ActivitySubmission::query()
            ->whereIn('course_activity_id', $activities->flatten()->pluck('id')->all())
            ->where(fn ($query) => $query->whereIn('course_roster_entry_id', $entries->modelKeys())->orWhereIn('user_id', $entryByUser->keys()->all()))
            ->get()
            ->sortBy(fn (ActivitySubmission $submission): int => $submission->course_roster_entry_id === null ? 0 : 1)
            ->keyBy(fn (ActivitySubmission $submission): string => $submission->course_activity_id.':'.($submission->course_roster_entry_id ?? $entryByUser->get($submission->user_id)));
        [$quizzes, $quizScores] = $assessments->contains('kind', AssessmentKind::OnlineQuizzes)
            ? $this->quizScores($course, $entries)
            : [collect(), collect()];
        $examMarks = CourseExamMark::query()
            ->whereIn('course_assessment_id', $assessments->where('kind', AssessmentKind::Exam)->when($forStudent, fn (Collection $exams): Collection => $exams->where('marks_hidden', false))->modelKeys())
            ->get()
            ->keyBy(fn (CourseExamMark $mark): string => $mark->course_assessment_id.':'.$mark->course_roster_entry_id);

        return $entries->map(function (CourseRosterEntry $entry) use ($assessments, $countedTypes, $activities, $submissions, $quizzes, $quizScores, $examMarks): array {
            $parts = [];

            foreach ($assessments as $part) {
                $parts[$part->id] = match ($part->kind) {
                    AssessmentKind::Exam => $this->examPart($part, $examMarks->get($part->id.':'.$entry->id)),
                    AssessmentKind::OnlineQuizzes => $this->quizPart($part, $quizzes, $quizScores, $entry->user_id),
                    AssessmentKind::Activities => $this->activityPart($part, $activities->only($countedTypes[$part->id])->flatten(1)->sortBy('sort_order')->values(), $submissions, $entry->id),
                };
            }

            $sessional = collect($assessments->filter->isSessional()->modelKeys())->map(fn (int $id): ?float => $parts[$id]['score'])->filter(fn (?float $score): bool => $score !== null);
            $all = collect($parts)->pluck('score')->filter(fn (?float $score): bool => $score !== null);

            return [
                'entry' => $entry,
                'parts' => $parts,
                'sessional' => $sessional->isEmpty() ? null : round($sessional->sum(), 2),
                'total' => $all->isEmpty() ? null : round($all->sum(), 2),
            ];
        })->values()->all();
    }

    /**
     * @return array{score: float|null, obtained?: float, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}
     */
    private function examPart(CourseAssessment $exam, ?CourseExamMark $mark): array
    {
        if ($mark === null || (float) $exam->out_of <= 0) {
            return ['score' => null, 'detail' => 'not marked yet', 'pending' => 0, 'items' => []];
        }

        return [
            'score' => round(min(1, (float) $mark->obtained / (float) $exam->out_of) * (float) $exam->weight, 2),
            'obtained' => (float) $mark->obtained,
            'detail' => $mark->is_absent ? 'absent'.($mark->absence_note === null ? '' : ': '.$mark->absence_note) : CourseAssessment::number((float) $mark->obtained).' / '.CourseAssessment::number((float) $exam->out_of),
            'pending' => 0,
            'items' => $mark->breakdown === null ? [] : array_map(
                fn (array $clo): array => self::item($clo['name'], (float) ($mark->breakdown[$clo['name']] ?? 0), (float) $clo['out_of']),
                $exam->breakdown ?? [],
            ),
        ];
    }

    /**
     * @param  Collection<int, CourseActivity>  $activities
     * @param  Collection<string, ActivitySubmission>  $submissions  keyed "activity id:roster entry id"
     * @return array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}
     */
    private function activityPart(CourseAssessment $category, Collection $activities, Collection $submissions, int $entryId): array
    {
        $items = [];
        $pending = 0;

        foreach ($activities as $activity) {
            $submission = $submissions->get($activity->id.':'.$entryId);
            $total = (float) $activity->total_marks;

            if ($total <= 0) {
                continue;
            }

            if ($submission !== null && $submission->status !== SubmissionStatus::Resubmit && $submission->obtained_marks !== null && $submission->graded_at !== null) {
                $items[] = self::item($activity->title, (float) $submission->obtained_marks, $total, $submission->is_absent, $submission->absence_note);
            } elseif ($submission !== null && ($submission->submitted_at !== null || $submission->status === SubmissionStatus::Resubmit)) {
                $pending++;
            } elseif ($activity->isPastDue()) {
                $items[] = self::item($activity->title, 0.0, $total);
            }
        }

        return $this->combine($category, $items, $pending, $pending > 0 ? $pending.' to grade' : null);
    }

    /**
     * The course's published online quizzes and each roster member's best submitted attempt (quiz id:user id).
     *
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array{0: Collection<int, CourseQuiz>, 1: Collection<string, array{score: float, max: float}>}
     */
    private function quizScores(Course $course, Collection $entries): array
    {
        $quizzes = $course->quizzes()->where('is_published', true)->withSum('questions', 'points')->get();
        $enrollmentUsers = $course->enrollments()->whereIn('user_id', $entries->pluck('user_id')->filter()->all())->pluck('user_id', 'id');
        $best = collect();

        QuizAttempt::query()
            ->whereIn('course_quiz_id', $quizzes->modelKeys())
            ->whereIn('course_enrollment_id', $enrollmentUsers->keys()->all())
            ->whereNotNull('submitted_at')
            ->get(['course_quiz_id', 'course_enrollment_id', 'score', 'max_score'])
            ->each(function (QuizAttempt $attempt) use ($enrollmentUsers, $best): void {
                $max = (float) $attempt->max_score;

                if ($max <= 0) {
                    return;
                }

                $key = $attempt->course_quiz_id.':'.$enrollmentUsers[$attempt->course_enrollment_id];
                $current = $best->get($key);

                if ($current === null || (float) $attempt->score / $max > $current['score'] / $current['max']) {
                    $best->put($key, ['score' => (float) $attempt->score, 'max' => $max]);
                }
            });

        return [$quizzes, $best];
    }

    /**
     * Every published quiz with questions counts: the best submitted attempt, or 0 out of its points when not taken.
     *
     * @param  Collection<int, CourseQuiz>  $quizzes
     * @param  Collection<string, array{score: float, max: float}>  $scores
     * @return array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}
     */
    private function quizPart(CourseAssessment $category, Collection $quizzes, Collection $scores, ?int $userId): array
    {
        $items = [];
        $notTaken = 0;

        foreach ($quizzes as $quiz) {
            $score = $userId === null ? null : $scores->get($quiz->id.':'.$userId);
            $points = (float) $quiz->questions_sum_points;

            if ($score !== null) {
                $items[] = self::item($quiz->title, $score['score'], $score['max']);
            } elseif ($points > 0) {
                $items[] = self::item($quiz->title, 0.0, $points);
                $notTaken++;
            }
        }

        return $this->combine($category, $items, 0, $notTaken > 0 ? $notTaken.' not taken' : null);
    }

    /**
     * @return array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}
     */
    private static function item(string $title, float $obtained, float $total, bool $absent = false, ?string $note = null): array
    {
        return ['title' => $title, 'obtained' => $obtained, 'total' => $total, 'absent' => $absent, 'note' => $note, 'counted' => true];
    }

    /**
     * The share of full marks (0 to 1) in the items that count: each counts equally, or by marks.
     *
     * @param  non-empty-array<int, array{obtained: float, total: float}>  $items
     */
    public static function fraction(CourseAssessment $category, array $items): float
    {
        return min(1, $category->weigh_by_marks
            ? array_sum(array_column($items, 'obtained')) / array_sum(array_column($items, 'total'))
            : array_sum(array_map(fn (array $item): float => $item['obtained'] / $item['total'], $items)) / count($items));
    }

    /**
     * A sessional category's score from its items: each counts equally (or by marks), the lowest N left out.
     *
     * @param  list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>  $items
     * @return array{score: float|null, detail: string, pending: int, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>}
     */
    private function combine(CourseAssessment $category, array $items, int $pending, ?string $note): array
    {
        if ($items === []) {
            return ['score' => null, 'detail' => $note ?? 'nothing yet', 'pending' => $pending, 'items' => []];
        }

        $all = $items;
        $counted = count($items);

        if ($category->count_best && $counted > $category->count_best) {
            uasort($items, fn (array $a, array $b): int => $b['obtained'] / $b['total'] <=> $a['obtained'] / $a['total']);
            $items = array_slice($items, 0, $category->count_best, true);

            foreach (array_keys($all) as $key) {
                $all[$key]['counted'] = isset($items[$key]);
            }
        }

        return [
            'score' => round(self::fraction($category, $items) * (float) $category->weight, 2),
            'detail' => trans_choice('{1} 1 item|[2,*] :count items', $counted).($counted > count($items) ? ', best '.count($items).' counted' : '').($note !== null ? ', '.$note : ''),
            'pending' => $pending,
            'items' => $all,
        ];
    }
}
