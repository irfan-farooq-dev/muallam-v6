<?php

namespace App\Services\Course;

use App\Enums\Course\AttendanceMark;
use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Class attendance for university classes: marks per roster student (P, A, L; NA from the day a student was
 * dropped), the attendance sheet, and the CSV in the university's layout.
 *
 * A class counts as conducted once its attendance is taken. A student's % is their presents (late counts as
 * present) out of the conducted classes they were marked for, so NA classes and classes before they were on the
 * roster don't count against them.
 */
class CourseAttendance
{
    public const NOT_APPLICABLE = 'NA';

    /**
     * @return array{
     *     classes: Collection<int, CourseClassSession>,
     *     planned: int,
     *     rows: list<array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|string|null>, presents: int, counted: int, percent: float|null}>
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
     * @return array{classes: Collection<int, CourseClassSession>, row: array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|string|null>, presents: int, counted: int, percent: float|null}}|null
     */
    public function forStudent(Course $course, User $user): ?array
    {
        $entry = $course->rosterEntries()->where('user_id', $user->getKey())->first();

        if ($entry === null) {
            return null;
        }

        $classes = $this->conductedClasses($course);
        $marks = $entry->attendances()
            ->whereIn('course_class_session_id', $classes->modelKeys())
            ->pluck('status', 'course_class_session_id')
            ->all();

        return ['classes' => $classes, 'row' => $this->row($entry, $classes, $marks)];
    }

    /**
     * Saves one class's marks. Students dropped by that day get none (NA).
     *
     * @param  array<int|string, string>  $marks  roster entry id => AttendanceMark value
     */
    public function record(CourseClassSession $classSession, array $marks): int
    {
        $entries = CourseRosterEntry::query()->where('course_id', $classSession->course_id)->get()->keyBy('id');
        $now = now();
        $rows = [];
        $notApplicable = [];

        foreach ($entries as $entry) {
            if ($entry->isDroppedBy($classSession->held_on)) {
                $notApplicable[] = $entry->id;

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

        DB::transaction(function () use ($classSession, $rows, $notApplicable): void {
            if ($notApplicable !== []) {
                $classSession->attendances()->whereIn('course_roster_entry_id', $notApplicable)->delete();
            }

            ClassAttendance::query()->upsert($rows, ['course_class_session_id', 'course_roster_entry_id'], ['status', 'updated_at']);
        });

        return count($rows);
    }

    /**
     * The university's attendance sheet as CSV rows: the class details, then Sr No, Roll No, Name, one column per
     * conducted class (P, A, L or NA), No. of Presents and %.
     *
     * @return list<list<string|int>>
     */
    public function csvRows(Course $course): array
    {
        $course->loadMissing('instructor:id,name', 'academicTerm', 'timetableSlots');
        $sheet = $this->sheet($course);
        $semester = trim(($course->semester_number ? 'Semester '.$course->semester_number : '').' '.($course->academicTerm ? '('.$course->academicTerm->name.')' : ''));
        $days = $course->timetableSlots->map->weekdayName()->unique()->implode(', ');

        $rows = [
            ['Course Name', $course->title],
            ['Course Code', (string) $course->code],
            ['Degree Program', (string) $course->degree_program],
            ['Batch', (string) $course->batch],
            ['Teacher', (string) $course->instructor?->name],
            ['Semester', $semester],
            ['Section', (string) $course->class_section],
            ['Days', $days],
            ['Total Lectures', $sheet['planned']],
            ['Conducted Lectures', $sheet['classes']->count()],
            [],
            array_merge(
                ['Sr No', 'Roll No', 'Name'],
                $sheet['classes']->map(fn (CourseClassSession $class): string => $class->held_on->format('d/m/Y'))->all(),
                ['No. of Presents', '%'],
            ),
        ];

        foreach ($sheet['rows'] as $index => $row) {
            $rows[] = array_merge(
                [$index + 1, $row['entry']->roll_number, $row['entry']->name],
                $sheet['classes']->map(fn (CourseClassSession $class): string => self::markCode($row['marks'][$class->id] ?? null))->all(),
                [$row['presents'], $row['percent'] === null ? '' : self::percentLabel($row['percent'])],
            );
        }

        return array_map(fn (array $row): array => array_map(self::safeCell(...), $row), $rows);
    }

    public static function markCode(AttendanceMark|string|null $mark): string
    {
        return $mark instanceof AttendanceMark ? $mark->code() : (string) $mark;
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
     * @param  Collection<int, CourseClassSession>  $classes
     * @param  array<int, AttendanceMark>  $marks  class id => mark
     * @return array{entry: CourseRosterEntry, marks: array<int, AttendanceMark|string|null>, presents: int, counted: int, percent: float|null}
     */
    private function row(CourseRosterEntry $entry, Collection $classes, array $marks): array
    {
        $cells = [];
        $presents = 0;
        $counted = 0;

        foreach ($classes as $class) {
            if ($entry->isDroppedBy($class->held_on)) {
                $cells[$class->id] = self::NOT_APPLICABLE;

                continue;
            }

            $mark = $marks[$class->id] ?? null;
            $cells[$class->id] = $mark;

            if ($mark !== null) {
                $counted++;
                $presents += $mark->countsAsPresent() ? 1 : 0;
            }
        }

        return [
            'entry' => $entry,
            'marks' => $cells,
            'presents' => $presents,
            'counted' => $counted,
            'percent' => $counted > 0 ? round($presents / $counted * 100, 2) : null,
        ];
    }

    /**
     * Spreadsheet apps run cells starting with = + - @ as formulas; names come from uploaded lists.
     */
    private static function safeCell(string|int $value): string|int
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
