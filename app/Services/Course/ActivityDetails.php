<?php

namespace App\Services\Course;

use App\Enums\Course\AttendanceMark;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;

/**
 * What a member sees about an activity besides its marks: the class it was held in with its lesson, and, for a
 * student on the roster, their own attendance that day and where the marks count. Nothing about other students.
 */
class ActivityDetails
{
    public function __construct(private CourseAttendance $attendance, private CourseResults $results) {}

    /**
     * `counted` is null unless the student's result says whether the activity is among those that count.
     *
     * @return array{class: CourseClassSession|null, attendance: AttendanceMark|null, part: string|null, best: int|null, counted: bool|null}
     */
    public function for(Course $course, CourseActivity $activity, User $user): array
    {
        $class = $this->attendance->classOf($activity)?->load('lecture:id,title');
        $entry = $course->isSelfPaced() ? null : $course->rosterEntries()->whereBelongsTo($user)->first();

        return [
            'class' => $class,
            'attendance' => $entry === null || $entry->isDropped() ? null : $class?->attendances()->whereBelongsTo($entry, 'rosterEntry')->first()?->status,
            ...$this->result($course, $activity, $entry),
        ];
    }

    /**
     * Only while the instructor shows the result.
     *
     * @return array{part: string|null, best: int|null, counted: bool|null}
     */
    private function result(Course $course, CourseActivity $activity, ?CourseRosterEntry $entry): array
    {
        $result = $entry !== null && $course->results_visible && ! $activity->marks_hidden ? $this->results->forEntry($course, $entry, true) : null;
        $countedTypes = $result === null ? [] : CourseResults::countedTypes($result['assessments']);
        $part = $result === null ? null : $result['assessments']->first(fn ($part): bool => in_array(CourseActivity::typeKey($activity->activity_type), $countedTypes[$part->id] ?? [], true));

        if ($part === null) {
            return ['part' => null, 'best' => null, 'counted' => null];
        }

        $items = collect($result['row']['parts'][$part->id]['items'])->where('title', $activity->title);

        return [
            'part' => $part->name,
            'best' => $part->count_best,
            'counted' => $part->count_best && $items->count() === 1 ? $items->first()['counted'] : null,
        ];
    }
}
