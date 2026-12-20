<?php

namespace App\Services\Course;

use App\Enums\Course\AttendanceMark;
use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use App\Support\CsvFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Importing attendance from the university's sheet (CSV): Sr. No., Roll No., Name, one column per class date
 * with P, A, L or NA, then No. of Presents and % (ignored; worked out again). Read first for a preview, then
 * saved: each date goes to that day's class, or a new make-up class when there is none.
 */
class AttendanceImport
{
    public function __construct(private CourseAttendance $attendance) {}

    /**
     * @return array{
     *     dates: list<array{date: string, class: string|null, future: bool}>,
     *     students: int,
     *     marks: array<int, array<string, string>>,
     *     unknown: list<string>,
     *     unclear: list<string>,
     *     errors: list<string>
     * }
     */
    public function read(Course $course, string $path): array
    {
        $result = ['dates' => [], 'students' => 0, 'marks' => [], 'unknown' => [], 'unclear' => [], 'errors' => []];
        $rows = CsvFile::read($path);
        $headingRow = collect($rows)->search(fn (array $row): bool => collect($row)->contains(fn (string $cell): bool => (bool) preg_match('/roll/i', $cell)));

        if ($headingRow === false) {
            $result['errors'][] = 'Could not find the heading row with "Roll No."';

            return $result;
        }

        $headings = $rows[$headingRow];
        $rollColumn = collect($headings)->search(fn (string $cell): bool => (bool) preg_match('/roll/i', $cell));
        $dateColumns = $this->dateColumns($headings);

        if ($dateColumns === []) {
            $result['errors'][] = 'No class dates were found in the heading row (e.g. 08/09/2026).';

            return $result;
        }

        $entries = $course->rosterEntries()->get()->keyBy('roll_number');
        $classes = $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->get()
            ->groupBy(fn (CourseClassSession $class): string => $class->held_on->toDateString());
        $today = CarbonImmutable::today();

        foreach ($dateColumns as $date) {
            $class = $classes->get($date)?->first();
            $result['dates'][] = [
                'date' => $date,
                'class' => $class?->timeLabel(),
                'future' => CarbonImmutable::parse($date)->gt($today),
            ];
        }

        foreach (array_slice($rows, $headingRow + 1, null, true) as $line => $row) {
            $roll = CourseRosterEntry::normalizeRollNumber((string) ($row[$rollColumn] ?? ''));

            if ($roll === '') {
                continue;
            }

            $entry = $entries->get($roll);

            if ($entry === null) {
                $result['unknown'][] = $roll;

                continue;
            }

            $result['students']++;

            foreach ($dateColumns as $index => $date) {
                $cell = trim((string) ($row[$index] ?? ''));
                $mark = self::mark($cell);

                if ($mark === false) {
                    $result['unclear'][] = "{$roll} on ".CarbonImmutable::parse($date)->format('j M').": “{$cell}”";
                } elseif ($mark !== null) {
                    $result['marks'][$entry->id][$date] = $mark->value;
                }
            }
        }

        return $result;
    }

    /**
     * Saves a read sheet. Future dates are skipped.
     *
     * @param  array{dates: list<array{date: string, class: string|null, future: bool}>, marks: array<int, array<string, string>>}  $sheet
     * @return array{classes: int, created: int, marks: int}
     */
    public function save(Course $course, array $sheet): array
    {
        $counts = ['classes' => 0, 'created' => 0, 'marks' => 0];

        DB::transaction(function () use ($course, $sheet, &$counts): void {
            foreach ($sheet['dates'] as $date) {
                if ($date['future']) {
                    continue;
                }

                $marks = [];

                foreach ($sheet['marks'] as $entryId => $byDate) {
                    if (isset($byDate[$date['date']])) {
                        $marks[$entryId] = $byDate[$date['date']];
                    }
                }

                if ($marks === []) {
                    continue;
                }

                $class = $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->whereDate('held_on', $date['date'])->first();

                if ($class === null) {
                    $class = $this->makeUpClass($course, CarbonImmutable::parse($date['date']));
                    $counts['created']++;
                }

                $counts['marks'] += $this->attendance->record($class, $marks);
                $counts['classes']++;
            }
        });

        return $counts;
    }

    /**
     * A class for a date on the sheet that isn't on the schedule, at that weekday's usual time.
     */
    private function makeUpClass(Course $course, CarbonImmutable $day): CourseClassSession
    {
        $slots = $course->timetableSlots()->get();
        $slot = $slots->firstWhere('weekday', $day->dayOfWeekIso) ?? $slots->first();

        return $course->classSessions()->create([
            'held_on' => $day->toDateString(),
            'starts_at' => $slot->starts_at ?? '09:00:00',
            'ends_at' => $slot->ends_at ?? '10:00:00',
            'room' => $slot?->room,
            'note' => 'Added from an attendance import',
        ]);
    }

    /**
     * P / Present, A / Absent, L / Leave; NA and empty cells give no mark (null); anything else is unclear (false).
     */
    private static function mark(string $cell): AttendanceMark|false|null
    {
        return match (strtolower($cell)) {
            'p', 'present' => AttendanceMark::Present,
            'a', 'absent' => AttendanceMark::Absent,
            'l', 'leave' => AttendanceMark::Leave,
            '', 'na', 'n/a', '-' => null,
            default => false,
        };
    }

    /**
     * Heading cells that are dates, as column => "Y-m-d". Day first (08/09/2026 is 8 September) unless a
     * heading shows the month comes first (09/15/2026).
     *
     * @param  list<string>  $headings
     * @return array<int, string>
     */
    private function dateColumns(array $headings): array
    {
        $numeric = [];
        $monthFirst = false;

        foreach ($headings as $index => $heading) {
            if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $heading, $match)) {
                $numeric[$index] = [(int) $match[1], (int) $match[2], (int) $match[3]];
            } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2}|\d{4})$/', $heading, $match)) {
                $year = (int) $match[3] < 100 ? 2000 + (int) $match[3] : (int) $match[3];
                $numeric[$index] = [$year, (int) $match[1], (int) $match[2], 'ambiguous'];
                $monthFirst = $monthFirst || (int) $match[2] > 12;
            } elseif (preg_match('/^(\d{1,2})[\-\s]([A-Za-z]{3,9})[\-\s,]*(\d{2}|\d{4})$/', $heading)) {
                $parsed = rescue(fn () => CarbonImmutable::parse($heading), null, report: false);

                if ($parsed !== null) {
                    $numeric[$index] = [$parsed->year, $parsed->month, $parsed->day];
                }
            }
        }

        $dates = [];

        foreach ($numeric as $index => $parts) {
            [$year, $month, $day] = isset($parts[3])
                ? ($monthFirst ? [$parts[0], $parts[1], $parts[2]] : [$parts[0], $parts[2], $parts[1]])
                : $parts;

            if (checkdate($month, $day, $year)) {
                $dates[$index] = sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        return $dates;
    }
}
