<?php

namespace App\Services\Course;

use App\Enums\Course\AssessmentKind;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * University class results from the marks scheme: each part scaled to its weight, the sessional subtotal (the
 * activity categories) and the total.
 *
 * Activity categories: an activity counts for a student once it is graded, or once its due time passed without
 * work handed in (0). Work handed in but not graded yet (or sent back to redo) doesn't count and is reported as pending. Exams count
 * once marks are entered.
 */
class CourseResults
{
    /**
     * The university scheme: Sessional 25 (split equally over the course's activity types), Midterm 35, Final 40.
     */
    public function useUniversityScheme(Course $course, float $midtermOutOf = 35, float $finalOutOf = 40): void
    {
        $types = $course->activities()->where('is_published', true)->pluck('activity_type')
            ->map(fn (string $type): string => trim($type))
            ->unique(fn (string $type): string => mb_strtolower($type))
            ->values();
        $types = $types->isEmpty() ? collect(['Assignment', 'Quiz']) : $types;
        $share = round(25 / $types->count(), 2);

        DB::transaction(function () use ($course, $types, $share, $midtermOutOf, $finalOutOf): void {
            $order = 0;

            foreach ($types as $index => $type) {
                $part = $course->assessments()->make([
                    'name' => mb_substr(str($type)->plural()->toString(), 0, CourseAssessment::NAME_MAX),
                    // The last share takes the rounding, so the parts add up to 25.
                    'weight' => $index === $types->count() - 1 ? round(25 - $share * ($types->count() - 1), 2) : $share,
                    'activity_type' => $type,
                    'sort_order' => ++$order,
                ]);
                $part->kind = AssessmentKind::Activities;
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
     * @return array{
     *     assessments: Collection<int, CourseAssessment>,
     *     weight: float,
     *     sessionalWeight: float,
     *     rows: list<array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int}>, sessional: float|null, total: float|null}>
     * }
     */
    public function sheet(Course $course): array
    {
        $assessments = $course->assessments()->get();
        $entries = $course->rosterEntries()->get();

        return [
            'assessments' => $assessments,
            'weight' => (float) $assessments->sum('weight'),
            'sessionalWeight' => (float) $assessments->where('kind', AssessmentKind::Activities)->sum('weight'),
            'rows' => $this->rows($course, $assessments, $entries),
        ];
    }

    /**
     * The student's own result, or null when they are not on the roster.
     *
     * @return array{assessments: Collection<int, CourseAssessment>, weight: float, sessionalWeight: float, row: array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int}>, sessional: float|null, total: float|null}}|null
     */
    public function forStudent(Course $course, User $user): ?array
    {
        $entry = $course->rosterEntries()->where('user_id', $user->getKey())->first();
        $assessments = $course->assessments()->get();

        if ($entry === null || $assessments->isEmpty()) {
            return null;
        }

        return [
            'assessments' => $assessments,
            'weight' => (float) $assessments->sum('weight'),
            'sessionalWeight' => (float) $assessments->where('kind', AssessmentKind::Activities)->sum('weight'),
            'row' => $this->rows($course, $assessments, collect([$entry]))[0],
        ];
    }

    /**
     * Saves an exam's marks (blank removes a student's marks).
     *
     * @param  array<int|string, string|int|float|null>  $marks  roster entry id => obtained
     */
    public function recordExam(CourseAssessment $exam, array $marks): int
    {
        $entryIds = CourseRosterEntry::query()->where('course_id', $exam->course_id)->pluck('id')->all();
        $now = now();
        $rows = [];
        $blank = [];

        foreach ($entryIds as $entryId) {
            $value = $marks[$entryId] ?? null;

            if ($value === null || $value === '') {
                $blank[] = $entryId;

                continue;
            }

            $rows[] = [
                'course_assessment_id' => $exam->id,
                'course_roster_entry_id' => $entryId,
                'obtained' => round((float) $value, 2),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($exam, $rows, $blank): void {
            $exam->examMarks()->whereIn('course_roster_entry_id', $blank)->delete();
            CourseExamMark::query()->upsert($rows, ['course_assessment_id', 'course_roster_entry_id'], ['obtained', 'updated_at']);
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
     * @return list<array{entry: CourseRosterEntry, parts: array<int, array{score: float|null, detail: string, pending: int}>, sessional: float|null, total: float|null}>
     */
    private function rows(Course $course, Collection $assessments, Collection $entries): array
    {
        $types = $assessments->where('kind', AssessmentKind::Activities)->pluck('activity_type')->map(fn (string $type): string => mb_strtolower($type))->all();
        $activities = $course->activities()
            ->where('is_published', true)
            ->get()
            ->filter(fn (CourseActivity $activity): bool => in_array(mb_strtolower(trim($activity->activity_type)), $types, true))
            ->groupBy(fn (CourseActivity $activity): string => mb_strtolower(trim($activity->activity_type)));
        $submissions = ActivitySubmission::query()
            ->whereIn('course_activity_id', $activities->flatten()->pluck('id')->all())
            ->whereIn('user_id', $entries->pluck('user_id')->filter()->all())
            ->get()
            ->keyBy(fn (ActivitySubmission $submission): string => $submission->course_activity_id.':'.$submission->user_id);
        $examMarks = CourseExamMark::query()
            ->whereIn('course_assessment_id', $assessments->where('kind', AssessmentKind::Exam)->modelKeys())
            ->get()
            ->keyBy(fn (CourseExamMark $mark): string => $mark->course_assessment_id.':'.$mark->course_roster_entry_id);

        return $entries->map(function (CourseRosterEntry $entry) use ($assessments, $activities, $submissions, $examMarks): array {
            $parts = [];

            foreach ($assessments as $part) {
                $parts[$part->id] = $part->isExam()
                    ? $this->examPart($part, $examMarks->get($part->id.':'.$entry->id))
                    : $this->activityPart($part, $activities->get(mb_strtolower($part->activity_type), collect()), $submissions, $entry->user_id);
            }

            $sessional = collect($assessments->where('kind', AssessmentKind::Activities)->modelKeys())->map(fn (int $id): ?float => $parts[$id]['score'])->filter(fn (?float $score): bool => $score !== null);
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
     * @return array{score: float|null, detail: string, pending: int}
     */
    private function examPart(CourseAssessment $exam, ?CourseExamMark $mark): array
    {
        if ($mark === null || (float) $exam->out_of <= 0) {
            return ['score' => null, 'detail' => 'not entered', 'pending' => 0];
        }

        return [
            'score' => round(min(1, (float) $mark->obtained / (float) $exam->out_of) * (float) $exam->weight, 2),
            'detail' => CourseAssessment::number((float) $mark->obtained).' / '.CourseAssessment::number((float) $exam->out_of),
            'pending' => 0,
        ];
    }

    /**
     * @param  Collection<int, CourseActivity>  $activities
     * @param  Collection<string, ActivitySubmission>  $submissions
     * @return array{score: float|null, detail: string, pending: int}
     */
    private function activityPart(CourseAssessment $category, Collection $activities, Collection $submissions, ?int $userId): array
    {
        $items = [];
        $pending = 0;

        foreach ($activities as $activity) {
            $submission = $userId === null ? null : $submissions->get($activity->id.':'.$userId);
            $total = (float) $activity->total_marks;

            if ($total <= 0) {
                continue;
            }

            if ($submission !== null && $submission->status !== SubmissionStatus::Resubmit && $submission->obtained_marks !== null && $submission->graded_at !== null) {
                $items[] = ['obtained' => (float) $submission->obtained_marks, 'total' => $total];
            } elseif ($submission !== null && ($submission->submitted_at !== null || $submission->status === SubmissionStatus::Resubmit)) {
                $pending++;
            } elseif ($activity->isPastDue()) {
                $items[] = ['obtained' => 0.0, 'total' => $total];
            }
        }

        if ($items === []) {
            return ['score' => null, 'detail' => $pending > 0 ? $pending.' to grade' : 'nothing yet', 'pending' => $pending];
        }

        $counted = count($items);

        if ($category->drop_lowest > 0 && $counted > $category->drop_lowest) {
            usort($items, fn (array $a, array $b): int => $a['obtained'] / $a['total'] <=> $b['obtained'] / $b['total']);
            $items = array_slice($items, $category->drop_lowest);
        }

        $fraction = $category->weigh_by_marks
            ? array_sum(array_column($items, 'obtained')) / array_sum(array_column($items, 'total'))
            : array_sum(array_map(fn (array $item): float => $item['obtained'] / $item['total'], $items)) / count($items);

        return [
            'score' => round(min(1, $fraction) * (float) $category->weight, 2),
            'detail' => trans_choice('{1} 1 item|[2,*] :count items', $counted).($counted > count($items) ? ', '.($counted - count($items)).' dropped' : '').($pending > 0 ? ', '.$pending.' to grade' : ''),
            'pending' => $pending,
        ];
    }
}
