<?php

namespace App\Services\Course;

use App\Enums\Course\SamplePosition;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marks for a university class's activities by roster row: the marks grid, and
 * keeping marks with the right student when a roster row is linked to (or unlinked from) a member.
 */
class ActivityMarks
{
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
     * lowest. Only papers that were written: absent and dropped students and marks below 1 are left out (also of the
     * average); ties go to the first roll number. Fewer when few are graded.
     *
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array{average: float|null, picks: array<string, array{entry: CourseRosterEntry, marks: float}>}
     */
    public function samplePicks(CourseActivity $activity, Collection $entries): array
    {
        $graded = collect($this->forEntries($activity, $entries))
            ->filter(fn (ActivitySubmission $submission): bool => $submission->status === SubmissionStatus::Graded && ! $submission->is_absent && (float) $submission->obtained_marks >= 1)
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
     * @param  array<int|string, mixed>  $absent  roster entry id => ticked as absent (counts as 0)
     * @param  array<int|string, string|null>  $notes  roster entry id => why they were absent
     */
    public function recordGrid(CourseActivity $activity, array $marks, User $grader, array $absent = [], array $notes = []): int
    {
        // Dropped students are read-only: their marks stay as they are.
        $entries = CourseRosterEntry::query()->where('course_id', $activity->course_id)->whereNull('dropped_on')->get();
        $existing = $this->forEntries($activity, $entries);
        $saved = 0;

        DB::transaction(function () use ($activity, $marks, $absent, $notes, $grader, $entries, $existing, &$saved): void {
            foreach ($entries as $entry) {
                if (! array_key_exists($entry->id, $marks) && empty($absent[$entry->id])) {
                    continue;
                }

                // A mark typed for a student still ticked as absent (e.g. after a retake) counts.
                $isAbsent = ! empty($absent[$entry->id]) && (float) ($marks[$entry->id] ?? 0) === 0.0;
                $value = $isAbsent ? 0 : ($marks[$entry->id] ?? null);
                $submission = $existing[$entry->id] ?? null;

                if ($value === null || $value === '') {
                    $this->clear($submission);

                    continue;
                }

                $this->grade($activity, $entry, $submission, (float) $value, $grader, $isAbsent, $notes[$entry->id] ?? null);
                $saved++;
            }
        });

        return $saved;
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
                            'obtained_marks' => $marked->obtained_marks, 'is_absent' => $marked->is_absent, 'absence_note' => $marked->absence_note, 'status' => SubmissionStatus::Graded,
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

    public function grade(CourseActivity $activity, CourseRosterEntry $entry, ?ActivitySubmission $submission, float $marks, User $grader, bool $isAbsent = false, ?string $absenceNote = null): ActivitySubmission
    {
        $submission ??= (new ActivitySubmission)->forceFill(['course_activity_id' => $activity->id]);

        $submission->forceFill([
            'course_roster_entry_id' => $entry->id,
            'user_id' => $submission->user_id ?? $entry->user_id,
            'obtained_marks' => round($marks, 2),
            'is_absent' => $isAbsent,
            'absence_note' => $isAbsent ? $absenceNote : null,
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

        $submission->forceFill(['obtained_marks' => null, 'is_absent' => false, 'status' => SubmissionStatus::Submitted, 'graded_at' => null])->save();
    }

    /**
     * An activity held in class and recorded afterwards: its type comes from the title ("Quiz 3" is a Quiz).
     */
    public function newActivity(Course $course, string $title, float $outOf): CourseActivity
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
}
