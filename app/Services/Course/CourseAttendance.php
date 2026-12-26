<?php

namespace App\Services\Course;

use App\Enums\Course\AttendanceMark;
use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Class attendance for university classes: marks per roster student (P, A, L), the attendance sheet, and the CSV
 * in the university's layout. Dropped students need no attendance: their row shows dashes and no %.
 *
 * A class counts as conducted once its attendance is taken. A student's % is their presents (leave counts as
 * absent) out of all conducted classes, also those they have no mark for yet (e.g. a student added late).
 */
class CourseAttendance
{
    /**
     * Absences at which a student's row on the sheet is highlighted: lightly from WARNING, darker from HIGH.
     */
    public const ABSENCES_WARNING = 7;

    public const ABSENCES_HIGH = 9;

    /**
     * @return array{
     *     classes: Collection<int, CourseClassSession>,
     *     activities: array<int, list<CourseActivity>>,
     *     planned: int,
     *     rows: list<array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|null>, presents: int, absences: int, unmarked: int, counted: int, percent: float|null}>
     * }
     */
    public function sheet(Course $course): array
    {
        $classes = $this->conductedClasses($course);
        $entries = $course->rosterEntries()->with('user:id,name,email')->get();
        $marks = ClassAttendance::query()
            ->whereIn('course_class_session_id', $classes->modelKeys())
            ->get(['course_class_session_id', 'course_roster_entry_id', 'status'])
            ->groupBy('course_roster_entry_id');

        return [
            'classes' => $classes,
            'activities' => $this->activitiesByClass($course, $classes, withDrafts: true),
            'planned' => $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->count(),
            'rows' => $entries->map(fn (CourseRosterEntry $entry): array => $this->row(
                $entry,
                $classes,
                ($marks->get($entry->id) ?? collect())->mapWithKeys(fn (ClassAttendance $mark): array => [$mark->course_class_session_id => $mark->status])->all(),
            ))->all(),
        ];
    }

    /**
     * The student's own row (for the classroom), or null when they are not on the roster.
     *
     * @return array{classes: Collection<int, CourseClassSession>, activities: array<int, list<CourseActivity>>, row: array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|null>, presents: int, absences: int, unmarked: int, counted: int, percent: float|null}}|null
     */
    public function forStudent(Course $course, User $user): ?array
    {
        $entry = $course->rosterEntries()->where('user_id', $user->getKey())->first();

        return $entry === null ? null : $this->forEntry($course, $entry);
    }

    /**
     * One student's row, with the activities of each class (drafts only for the instructor).
     *
     * @return array{classes: Collection<int, CourseClassSession>, activities: array<int, list<CourseActivity>>, row: array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|null>, presents: int, absences: int, unmarked: int, counted: int, percent: float|null}}
     */
    public function forEntry(Course $course, CourseRosterEntry $entry, bool $withDrafts = false): array
    {
        $classes = $this->conductedClasses($course);
        $marks = $entry->attendances()
            ->whereIn('course_class_session_id', $classes->modelKeys())
            ->pluck('status', 'course_class_session_id')
            ->all();

        return [
            'classes' => $classes,
            'activities' => $this->activitiesByClass($course, $classes, $withDrafts),
            'row' => $this->row($entry, $classes, $marks),
        ];
    }

    /**
     * Saves one class's marks. Dropped students get none.
     *
     * @param  array<int|string, string>  $marks  roster entry id => AttendanceMark value
     */
    public function record(CourseClassSession $classSession, array $marks): int
    {
        $entries = CourseRosterEntry::query()->where('course_id', $classSession->course_id)->get()->keyBy('id');
        $now = now();
        $rows = [];
        $dropped = [];

        foreach ($entries as $entry) {
            if ($entry->isDropped()) {
                $dropped[] = $entry->id;

                continue;
            }

            $mark = AttendanceMark::tryFrom((string) ($marks[$entry->id] ?? ''));

            if ($mark !== null) {
                $rows[] = [
                    'course_class_session_id' => $classSession->id,
                    'course_roster_entry_id' => $entry->id,
                    'status' => $mark->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($classSession, $rows, $dropped): void {
            if ($dropped !== []) {
                $classSession->attendances()->whereIn('course_roster_entry_id', $dropped)->delete();
            }

            ClassAttendance::query()->upsert($rows, ['course_class_session_id', 'course_roster_entry_id'], ['status', 'updated_at']);
        });

        return count($rows);
    }

    /**
     * Saves one student's marks for the classes whose attendance was taken; an empty mark takes theirs away. Classes
     * not in `$marks` stay as they are.
     *
     * @param  array<int|string, string|null>  $marks  class id => AttendanceMark value
     */
    public function recordForEntry(Course $course, CourseRosterEntry $entry, array $marks): int
    {
        $now = now();
        $rows = [];
        $blank = [];

        foreach ($this->conductedClasses($course)->modelKeys() as $classId) {
            if (! array_key_exists($classId, $marks)) {
                continue;
            }

            $mark = AttendanceMark::tryFrom((string) $marks[$classId]);

            if ($mark === null) {
                $blank[] = $classId;

                continue;
            }

            $rows[] = [
                'course_class_session_id' => $classId,
                'course_roster_entry_id' => $entry->id,
                'status' => $mark->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($entry, $rows, $blank): void {
            $entry->attendances()->whereIn('course_class_session_id', $blank)->delete();
            ClassAttendance::query()->upsert($rows, ['course_class_session_id', 'course_roster_entry_id'], ['status', 'updated_at']);
        });

        return count($rows);
    }

    /**
     * The university's attendance sheet as CSV rows: the class details, then Sr No, Roll No, Name, one column per
     * conducted class (P, A or L), No. of Presents, No. of Absences and %. Dropped students: empty cells, % "Dropped".
     *
     * @return list<list<string|int>>
     */
    public function csvRows(Course $course): array
    {
        $sheet = $this->sheet($course);
        $rows = array_map(fn (string $label, string $value): array => [$label, $value], array_keys($course->classSheetDetails()), $course->classSheetDetails());

        array_push(
            $rows,
            ['Total Lectures', $sheet['planned']],
            ['Conducted Lectures', $sheet['classes']->count()],
            [],
            array_merge(
                ['Sr No', 'Roll No', 'Name'],
                $sheet['classes']->map(fn (CourseClassSession $class): string => $class->held_on->format('d/m/Y'))->all(),
                ['No. of Presents', 'No. of Absences', '%'],
            ),
        );

        foreach ($sheet['rows'] as $index => $row) {
            $dropped = $row['entry']->isDropped();
            $rows[] = array_merge(
                [$index + 1, $row['entry']->roll_number, $row['entry']->name],
                $sheet['classes']->map(fn (CourseClassSession $class): string => self::markCode($row['marks'][$class->id] ?? null))->all(),
                $dropped
                    ? ['', '', 'Dropped']
                    : [$row['presents'], $row['absences'], $row['percent'] === null ? '' : self::percentLabel($row['percent'])],
            );
        }

        return array_map(fn (array $row): array => array_map(self::safeCell(...), $row), $rows);
    }

    /**
     * The highlight class of a row on the sheet: "absences-high", "absences-warning" or null.
     *
     * @param  array{entry: CourseRosterEntry, absences: int}  $row
     */
    public static function absencesLevel(array $row): ?string
    {
        return match (true) {
            $row['entry']->isDropped() => null,
            $row['absences'] >= self::ABSENCES_HIGH => 'absences-high',
            $row['absences'] >= self::ABSENCES_WARNING => 'absences-warning',
            default => null,
        };
    }

    public static function markCode(?AttendanceMark $mark): string
    {
        return $mark?->code() ?? '';
    }

    /**
     * "87.5", "100", "0".
     */
    public static function percentLabel(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }

    /**
     * Classes whose attendance was taken (not called off), in order.
     *
     * @return Collection<int, CourseClassSession>
     */
    private function conductedClasses(Course $course): Collection
    {
        return $course->classSessions()
            ->where('status', ClassSessionStatus::Scheduled)
            ->whereHas('attendances')
            ->get();
    }

    /**
     * The class an activity is held in: the one the instructor chose, or without one the class on its due day (not
     * for assignments and projects).
     */
    public function classOf(CourseActivity $activity): ?CourseClassSession
    {
        if ($activity->course_class_session_id !== null || $activity->due_at === null || $activity->isTakeHome()) {
            return $activity->classSession;
        }

        return CourseClassSession::query()
            ->where('course_id', $activity->course_id)
            ->where('status', ClassSessionStatus::Scheduled)
            ->whereDate('held_on', $activity->due_at->toDateString())
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * The quizzes, labs and other activities of each class: the class chosen on the activity, or without one the
     * class on its due day. Assignments and projects are only on a class the instructor chose. Classes without any are left out.
     *
     * @param  Collection<int, CourseClassSession>  $classes
     * @return array<int, list<CourseActivity>> class id => activities
     */
    private function activitiesByClass(Course $course, Collection $classes, bool $withDrafts): array
    {
        $classIdsByDay = $classes->reverse()->mapWithKeys(fn (CourseClassSession $class): array => [$class->held_on->toDateString() => $class->id]);
        $byClass = [];

        foreach ($course->activities()->when(! $withDrafts, fn ($query) => $query->where('is_published', true))->get() as $activity) {
            $classId = $activity->course_class_session_id
                ?? ($activity->isTakeHome() ? null : $classIdsByDay->get((string) $activity->due_at?->toDateString()));

            if ($classId !== null && $classes->contains('id', $classId)) {
                $byClass[$classId][] = $activity;
            }
        }

        return $byClass;
    }

    /**
     * @param  Collection<int, CourseClassSession>  $classes
     * @param  array<int, AttendanceMark>  $marks  class id => mark
     * @return array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|null>, presents: int, absences: int, unmarked: int, counted: int, percent: float|null}
     */
    private function row(CourseRosterEntry $entry, Collection $classes, array $marks): array
    {
        $cells = [];
        $presents = 0;
        $marked = 0;

        foreach ($classes as $class) {
            $mark = $entry->isDropped() ? null : ($marks[$class->id] ?? null);
            $cells[$class->id] = $mark;

            if ($mark !== null) {
                $marked++;
                $presents += $mark->countsAsPresent() ? 1 : 0;
            }
        }

        $counted = $entry->isDropped() ? 0 : $classes->count();

        return [
            'entry' => $entry,
            'marks' => $cells,
            'presents' => $presents,
            'absences' => $marked - $presents,
            'unmarked' => $counted - $marked,
            'counted' => $counted,
            'percent' => $counted > 0 ? round($presents / $counted * 100, 2) : null,
        ];
    }

    /**
     * Spreadsheet apps run cells starting with = + - @ as formulas; names come from uploaded lists.
     */
    public static function safeCell(string|int $value): string|int
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
