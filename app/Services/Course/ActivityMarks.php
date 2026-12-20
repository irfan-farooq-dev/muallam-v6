<?php

namespace App\Services\Course;

use App\Enums\Course\SamplePosition;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Support\CsvFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marks for a university class's activities by roster row: the marks grid, the gradebook CSV import, and
 * keeping marks with the right student when a roster row is linked to (or unlinked from) a member.
 */
class ActivityMarks
{
    public const IMPORT_ROWS_MAX = 1000;

    /**
     * Each roster row's record for the activity: the row's own, or the linked member's.
     *
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array<int, ActivitySubmission> roster entry id => submission
     */
    public function forEntries(CourseActivity $activity, Collection $entries): array
    {
        $submissions = $activity->submissions()->get();
        $byEntry = $submissions->whereNotNull('course_roster_entry_id')->keyBy('course_roster_entry_id');
        $byUser = $submissions->whereNotNull('user_id')->keyBy('user_id');
        $found = [];

        foreach ($entries as $entry) {
            $submission = $byEntry->get($entry->id) ?? ($entry->user_id !== null ? $byUser->get($entry->user_id) : null);

            if ($submission !== null) {
                $found[$entry->id] = $submission;
            }
        }

        return $found;
    }

    /**
     * The students whose papers make good samples: the highest marks, the one nearest the class average and the
     * lowest (dropped students left out; ties go to the first roll number). Fewer when few are graded.
     *
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array{average: float|null, picks: array<string, array{entry: CourseRosterEntry, marks: float}>}
     */
    public function samplePicks(CourseActivity $activity, Collection $entries): array
    {
        $graded = collect($this->forEntries($activity, $entries))
            ->filter(fn (ActivitySubmission $submission): bool => $submission->status === SubmissionStatus::Graded && $submission->obtained_marks !== null)
            ->map(fn (ActivitySubmission $submission, int $entryId): array => ['entry' => $entries->firstWhere('id', $entryId), 'marks' => (float) $submission->obtained_marks])
            ->reject(fn (array $pick): bool => $pick['entry']->isDropped())
            ->sortBy(fn (array $pick): string => $pick['entry']->roll_number)
            ->values();

        if ($graded->isEmpty()) {
            return ['average' => null, 'picks' => []];
        }

        $average = $graded->avg('marks');
        $highest = $graded->sortByDesc('marks')->first();
        $lowest = $graded->sortBy('marks')->first();
        $others = $graded->reject(fn (array $pick): bool => $pick['entry']->is($highest['entry']) || $pick['entry']->is($lowest['entry']));
        $middle = ($others->isNotEmpty() ? $others : $graded)->sortBy(fn (array $pick): float => abs($pick['marks'] - $average))->first();

        return [
            'average' => round($average, 2),
            'picks' => array_filter([
                SamplePosition::Highest->value => $highest,
                SamplePosition::Average->value => $graded->count() > 2 ? $middle : null,
                SamplePosition::Lowest->value => $graded->count() > 1 ? $lowest : null,
            ]),
        ];
    }

    /**
     * Saves the marks grid: a number grades the student, an empty box takes the mark away (work they handed in
     * stays, waiting to be graded). Students aren't notified one by one.
     *
     * @param  array<int|string, string|int|float|null>  $marks  roster entry id => marks
     */
    public function recordGrid(CourseActivity $activity, array $marks, User $grader): int
    {
        $entries = CourseRosterEntry::query()->where('course_id', $activity->course_id)->get();
        $existing = $this->forEntries($activity, $entries);
        $saved = 0;

        DB::transaction(function () use ($activity, $marks, $grader, $entries, $existing, &$saved): void {
            foreach ($entries as $entry) {
                if (! array_key_exists($entry->id, $marks) && ! array_key_exists((string) $entry->id, $marks)) {
                    continue;
                }

                $value = $marks[$entry->id] ?? null;
                $submission = $existing[$entry->id] ?? null;

                if ($value === null || $value === '') {
                    $this->clear($submission);

                    continue;
                }

                $this->grade($activity, $entry, $submission, (float) $value, $grader);
                $saved++;
            }
        });

        return $saved;
    }

    /**
     * Imports marks from a gradebook CSV: a "Roll No" column and one column per activity, headed with the
     * activity's title. A heading with the total in brackets, e.g. "Quiz 3 (10)", creates the activity when it
     * doesn't exist yet and `createMissing` is on (type from the title, "Quiz"; marked in class; published
     * quietly). A, Abs or Absent counts as 0; empty cells are left alone.
     *
     * @return array{marks: int, created: list<string>, columns: list<string>, errors: list<string>}
     */
    public function import(Course $course, UploadedFile $file, bool $createMissing, User $grader): array
    {
        $result = ['marks' => 0, 'created' => [], 'columns' => [], 'errors' => []];
        $rows = CsvFile::read($file->getRealPath());

        if ($rows === []) {
            $result['errors'][] = 'The file is empty.';

            return $result;
        }

        $headings = $rows[0];
        $rollColumn = collect($headings)->search(fn (string $heading): bool => (bool) preg_match('/roll|reg(istration)?\b|reg\.?\s*no/i', $heading));

        if ($rollColumn === false) {
            $result['errors'][] = 'Could not find the "Roll No" column in the first row.';

            return $result;
        }

        $entries = $course->rosterEntries()->get()->keyBy('roll_number');
        $activities = $course->activities()->get();
        $columns = [];

        foreach ($headings as $index => $heading) {
            if ($index === $rollColumn || $heading === '' || self::isIgnoredHeading($heading)) {
                continue;
            }

            [$title, $outOf] = self::parseHeading($heading);
            $activity = $activities->first(fn (CourseActivity $activity): bool => mb_strtolower(Str::squish($activity->title)) === mb_strtolower($title));

            if ($activity === null && $createMissing && $outOf !== null) {
                $activity = $this->createActivity($course, $title, $outOf);
                $activities->push($activity);
                $result['created'][] = $activity->title;
            }

            if ($activity === null) {
                $result['errors'][] = "Column “{$heading}” skipped: no activity is called “{$title}”".($outOf === null ? ' (to create it, add its total, e.g. “'.$title.' (10)”, and tick “Create missing activities”).' : '.');

                continue;
            }

            $columns[$index] = $activity;
            $result['columns'][] = $activity->title;
        }

        DB::transaction(function () use ($rows, $rollColumn, $columns, $entries, $grader, &$result): void {
            $existing = collect($columns)->unique('id')->mapWithKeys(fn (CourseActivity $activity): array => [$activity->id => $this->forEntries($activity, $entries)]);

            foreach (array_slice($rows, 1, self::IMPORT_ROWS_MAX, true) as $line => $row) {
                $roll = CourseRosterEntry::normalizeRollNumber((string) ($row[$rollColumn] ?? ''));

                if ($roll === '') {
                    continue;
                }

                $entry = $entries->get($roll);

                if ($entry === null) {
                    $result['errors'][] = 'Line '.($line + 1).": roll number {$roll} is not on the roster.";

                    continue;
                }

                foreach ($columns as $index => $activity) {
                    $cell = trim((string) ($row[$index] ?? ''));

                    if ($cell === '' || $cell === '-') {
                        continue;
                    }

                    $value = preg_match('/^(a|abs|absent)$/i', $cell) ? 0.0 : (is_numeric($cell) ? (float) $cell : null);

                    if ($value === null || $value < 0 || $value > (float) $activity->total_marks) {
                        $result['errors'][] = 'Line '.($line + 1).", {$activity->title}: “{$cell}” is not a mark from 0 to ".CourseAssessment::number((float) $activity->total_marks).'.';

                        continue;
                    }

                    $submission = $existing[$activity->id][$entry->id] ?? null;
                    $existing->put($activity->id, [$entry->id => $this->grade($activity, $entry, $submission, $value, $grader)] + $existing->get($activity->id, []));
                    $result['marks']++;
                }
            }
        });

        return $result;
    }

    /**
     * After a roster row is linked to a member: marks given to the row become the member's (merged with work
     * they handed in), and their own work is filed under the row. After it is unlinked, the old member's own
     * work leaves the row.
     */
    public function entryLinkChanged(CourseRosterEntry $entry, ?int $previousUserId): void
    {
        $activityIds = CourseActivity::query()->where('course_id', $entry->course_id)->pluck('id');

        DB::transaction(function () use ($entry, $previousUserId, $activityIds): void {
            if ($previousUserId !== null) {
                ActivitySubmission::query()->whereIn('course_activity_id', $activityIds)
                    ->where('course_roster_entry_id', $entry->id)->where('user_id', $previousUserId)
                    ->update(['course_roster_entry_id' => null]);
            }

            if ($entry->user_id === null) {
                return;
            }

            $rowOnly = ActivitySubmission::query()->whereIn('course_activity_id', $activityIds)
                ->where('course_roster_entry_id', $entry->id)->whereNull('user_id')->get()->keyBy('course_activity_id');
            $theirs = ActivitySubmission::query()->whereIn('course_activity_id', $activityIds)
                ->where('user_id', $entry->user_id)->get()->keyBy('course_activity_id');

            foreach ($theirs as $activityId => $submission) {
                $marked = $rowOnly->pull($activityId);

                if ($marked !== null) {
                    if ($submission->obtained_marks === null && $marked->obtained_marks !== null) {
                        $submission->forceFill([
                            'obtained_marks' => $marked->obtained_marks, 'status' => SubmissionStatus::Graded,
                            'graded_at' => $marked->graded_at, 'graded_by' => $marked->graded_by,
                        ]);
                    }

                    $marked->delete();
                }

                $submission->forceFill(['course_roster_entry_id' => $entry->id])->save();
            }

            foreach ($rowOnly as $marked) {
                $marked->forceFill(['user_id' => $entry->user_id])->save();
            }
        });
    }

    private function grade(CourseActivity $activity, CourseRosterEntry $entry, ?ActivitySubmission $submission, float $marks, User $grader): ActivitySubmission
    {
        $submission ??= (new ActivitySubmission)->forceFill(['course_activity_id' => $activity->id]);

        $submission->forceFill([
            'course_roster_entry_id' => $entry->id,
            'user_id' => $submission->user_id ?? $entry->user_id,
            'obtained_marks' => round($marks, 2),
            'status' => SubmissionStatus::Graded,
            'graded_at' => now(),
            'graded_by' => $grader->getKey(),
        ])->save();

        return $submission;
    }

    private function clear(?ActivitySubmission $submission): void
    {
        if ($submission === null) {
            return;
        }

        if ($submission->submitted_at === null) {
            $submission->delete();

            return;
        }

        $submission->forceFill(['obtained_marks' => null, 'status' => SubmissionStatus::Submitted, 'graded_at' => null])->save();
    }

    private function createActivity(Course $course, string $title, float $outOf): CourseActivity
    {
        $type = Str::squish((string) preg_replace('/[\s\-_#]*(no\.?\s*)?\d+$/i', '', $title)) ?: 'Activity';
        $activity = new CourseActivity([
            'activity_type' => mb_substr(Str::ucfirst($type), 0, 50),
            'title' => mb_substr($title, 0, 255),
            'total_marks' => $outOf,
            'requires_submission' => false,
            'is_published' => true,
        ]);
        $activity->course()->associate($course);
        // Already held: due now, so students who have no marks count as 0 in the results.
        $activity->due_at = now()->subMinute();
        $activity->sort_order = (int) $course->activities()->max('sort_order') + 1;
        $activity->save();

        return $activity;
    }

    /**
     * "Quiz 3 (10)" → ["Quiz 3", 10.0]; "Quiz 3" → ["Quiz 3", null].
     *
     * @return array{0: string, 1: float|null}
     */
    private static function parseHeading(string $heading): array
    {
        if (preg_match('/^(.*?)\s*[\(\[]\s*(?:out\s*of\s*)?(\d+(?:\.\d+)?)\s*[\)\]]$/i', Str::squish($heading), $match) && $match[1] !== '') {
            return [Str::squish($match[1]), (float) $match[2]];
        }

        return [Str::squish($heading), null];
    }

    private static function isIgnoredHeading(string $heading): bool
    {
        return (bool) preg_match('/^(sr\.?|s\.?\s*no\.?|sr\.?\s*no\.?|serial|#|name|student\s*name|email|e-mail|total|sessional|percentage|%|grade|remarks?)\b/i', Str::squish($heading));
    }
}
