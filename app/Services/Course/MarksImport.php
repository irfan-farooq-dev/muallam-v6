<?php

namespace App\Services\Course;

use App\Enums\Course\ClassSessionStatus;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Support\CsvFile;
use App\Support\XlsxFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importing marks from the instructor's own sheet (CSV or Excel): Roll No. and one column per quiz, lab, assignment or exam.
 * Read first for a preview, then saved.
 *
 * Headings: "Quiz 1 (T.M: 10) - Date: 17-09-2026" (also "Quiz 1 (10)" or just "Quiz 1" for an activity that
 * exists). Dates are day first; the activity is linked to that day's class. "Midterm CLO 1 (30)", "Midterm (T.M: 50)"
 * and "Final ..." go to the exam of that name in the marks scheme. Question columns ("Midterm Q1") and columns
 * without a total that match nothing are ignored.
 *
 * Cells: a number; "Absent" counts as 0, and so do any other words ("SSI Visit", "Absent (ill)"), kept as the comment
 * on the absence; an empty cell counts as absent too unless the student already has marks or handed in work.
 * Dropped students are skipped. Students who aren't on the roster are offered to be added (`newStudents`); their
 * cells have the key "new:ROLL" until then.
 */
class MarksImport
{
    public const ROWS_MAX = 1000;

    private const NEW_STUDENT = 'new:';

    /**
     * Words ("SSI Visit", "Ill, came 2 days later"), but not a mistyped number ("l5", "7 marks").
     */
    private const WORDS = '/^\p{L}[\p{L}\s.\/\'&-]*$|^\p{L}{2}/u';

    private const EXAMS = ['mid' => 'Midterm', 'final' => 'Final'];

    public function __construct(private ActivityMarks $marks, private CourseResults $results, private CourseRoster $roster) {}

    /**
     * What the sheet would save. `cells` and exam `cells` are roster entry id (or "new:ROLL") => marks and whether absent.
     *
     * @return array{
     *     activities: list<array{id: int|null, title: string, total: float, old_total: float|null, date: string|null, class_id: int|null, class: string|null, cells: array<int|string, array{marks: float, absent: bool, note: string|null}>, new: int, changed: int, absent: int}>,
     *     exams: list<array{id: int|null, name: string, total: float, date: string|null, old_total: float|null, breakdown: list<array{name: string, out_of: float}>, cells: array<int|string, array{marks: float, absent: bool, note: string|null, parts: array<string, float>}>, new: int, changed: int, absent: int}>,
     *     students: int, newStudents: array<string, array{name: string, email: string|null}>, addsScheme: bool,
     *     changes: list<string>, empty: array<string, list<string>>, words: array<string, list<string>>, noMarks: list<string>,
     *     dropped: list<string>, unknown: list<string>, missing: list<string>, unclear: list<string>, skipped: list<string>, errors: list<string>
     * }
     */
    public function read(Course $course, string $path, bool $createMissing = true, bool $emptyIsAbsent = true): array
    {
        $sheet = [
            'activities' => [], 'exams' => [], 'students' => 0, 'newStudents' => [], 'addsScheme' => false,
            'changes' => [], 'empty' => [], 'words' => [], 'noMarks' => [],
            'dropped' => [], 'unknown' => [], 'missing' => [], 'unclear' => [], 'skipped' => [], 'errors' => [],
        ];
        $isRollHeading = fn (string $cell): bool => (bool) preg_match('/\broll\b|\breg(istration)?\b/i', $cell);
        $findHeadingRow = fn (array $rows): int|false => collect($rows)->take(20)->search(fn (array $row): bool => collect($row)->contains($isRollHeading));

        try {
            $tabs = XlsxFile::isXlsx($path) ? XlsxFile::sheets($path) : [CsvFile::read($path)];
        } catch (RuntimeException $exception) {
            $sheet['errors'][] = $exception->getMessage();

            return $sheet;
        }

        // An Excel file's first tab with a roll number column.
        $rows = collect($tabs)->first(fn (array $rows): bool => $findHeadingRow($rows) !== false) ?? $tabs[0] ?? [];
        $headingRow = $findHeadingRow($rows);

        if ($headingRow === false) {
            $sheet['errors'][] = $rows === [] ? 'The file is empty.' : 'Could not find the heading row with "Roll No."';

            return $sheet;
        }

        $headings = $rows[$headingRow];
        $rollColumn = collect($headings)->search($isRollHeading);
        $nameColumn = collect($headings)->search(fn (string $cell): bool => (bool) preg_match('/^(student\'?s?\s*)?name\b/i', trim($cell)));
        [$activityColumns, $examColumns] = $this->columns($course, $headings, $rollColumn, $createMissing, $sheet);

        if ($activityColumns === [] && $examColumns === []) {
            $sheet['errors'][] = 'No marks columns were found. Head each one with its name and total, e.g. "Quiz 1 (T.M: 10) - Date: 17-09-2026".';

            return $sheet;
        }

        $students = $this->studentRows($course, array_slice($rows, $headingRow + 1, self::ROWS_MAX, true), $rollColumn, $nameColumn === false ? null : $nameColumn, $sheet);

        foreach ($activityColumns as $index => $column) {
            $this->readActivity($course, $column, $index, $students, $emptyIsAbsent, $sheet);
        }

        foreach ($examColumns as $exam) {
            $this->readExam($exam, $students, $emptyIsAbsent, $sheet);
        }

        $this->listStudentsWithoutMarks($students, $sheet);
        $sheet['addsScheme'] = collect($sheet['exams'])->contains('id', null);

        return $sheet;
    }

    /**
     * Saves a read sheet. Marks that are new to an activity or exam stay hidden from students until the instructor
     * shows them; corrections to marks students already see show at once.
     *
     * @param  array<string, mixed>  $sheet  from read()
     * @param  list<string>  $addRollNumbers  the sheet's new students to put on the roster; the others are skipped
     * @param  array<int|string, int|string|null>  $classIds  column number => the class chosen for a date without one
     * @return array{marks: int, created: list<string>, hidden: bool, added: int}
     */
    public function save(Course $course, array $sheet, User $grader, array $addRollNumbers = [], array $classIds = []): array
    {
        $result = ['marks' => 0, 'created' => [], 'hidden' => false, 'added' => 0, 'new_ids' => [], 'changed_ids' => []];

        foreach ($sheet['activities'] as $index => $column) {
            if (array_key_exists('suggested_class_id', $column) && array_key_exists($index, $classIds)) {
                $sheet['activities'][$index] = ['class_id' => $classIds[$index] === null ? null : (int) $classIds[$index], 'class_chosen' => true] + $column;
            }
        }

        DB::transaction(function () use ($course, $sheet, $grader, $addRollNumbers, &$result): void {
            $newStudents = array_intersect_key($sheet['newStudents'] ?? [], array_flip($addRollNumbers));
            $result['added'] = $this->roster->addStudents($course, $newStudents);
            $sheet = $this->withAddedStudents($course, $sheet, array_keys($newStudents));
            $entries = $course->rosterEntries()->whereNull('dropped_on')->get()->keyBy('id');

            foreach ($sheet['activities'] as $column) {
                $activity = $this->saveActivity($course, $column, $result);
                $existing = $this->marks->forEntries($activity, $entries);

                if ($activity->wasRecentlyCreated) {
                    $result['new_ids'][] = $activity->id;
                } elseif ($column['changed'] > 0 || $column['old_total'] !== null) {
                    $result['changed_ids'][] = $activity->id;
                }

                if ($activity->wasRecentlyCreated || collect($existing)->every(fn (ActivitySubmission $submission): bool => $submission->graded_at === null)) {
                    $activity->forceFill(['marks_hidden' => true])->save();
                }

                foreach ($column['cells'] as $entryId => $cell) {
                    $entry = $entries->get($entryId);
                    $submission = $existing[$entryId] ?? null;

                    if ($entry === null || self::sameMark($submission?->status === SubmissionStatus::Graded ? $submission->obtained_marks : null, (bool) $submission?->is_absent, $submission?->absence_note, $cell)) {
                        continue;
                    }

                    $this->marks->grade($activity, $entry, $submission, $cell['marks'], $grader, $cell['absent'], $cell['note'] ?? $submission?->absence_note);
                    $result['marks']++;
                }

                $result['hidden'] = $result['hidden'] || $activity->marks_hidden;
            }

            if ($sheet['addsScheme'] && ! $course->assessments()->exists()) {
                $this->results->useQuizzesAndLabsScheme($course);
            }

            foreach ($sheet['exams'] as $exam) {
                $this->saveExam($course, $exam, $entries, $result);
            }
        });

        return $result;
    }

    /**
     * The sheet with the added students' cells under their new roster rows.
     *
     * @param  array<string, mixed>  $sheet
     * @param  list<string>  $rollNumbers
     * @return array<string, mixed>
     */
    private function withAddedStudents(Course $course, array $sheet, array $rollNumbers): array
    {
        $entryIds = $course->rosterEntries()->whereIn('roll_number', $rollNumbers)->pluck('id', 'roll_number');

        foreach (['activities', 'exams'] as $kind) {
            foreach ($sheet[$kind] as $index => $column) {
                foreach ($entryIds as $rollNumber => $entryId) {
                    if (isset($column['cells'][self::NEW_STUDENT.$rollNumber])) {
                        $sheet[$kind][$index]['cells'][$entryId] = $column['cells'][self::NEW_STUDENT.$rollNumber];
                    }
                }
            }
        }

        return $sheet;
    }

    /**
     * The sheet's columns: activities by column number, and each exam with its columns.
     *
     * @param  list<string>  $headings
     * @param  array<string, mixed>  $sheet
     * @return array{0: array<int, array{activity: CourseActivity|null, title: string, total: float, date: string|null}>, 1: array<string, array{assessment: CourseAssessment|null, name: string, date?: string|null, columns: array<int, array{name: string|null, out_of: float}>}>}
     */
    private function columns(Course $course, array $headings, int $rollColumn, bool $createMissing, array &$sheet): array
    {
        $activities = $course->activities()->get()->keyBy(fn (CourseActivity $activity): string => self::key($activity->title));
        $assessments = $course->assessments()->get();
        $activityColumns = [];
        $examColumns = [];
        $seen = [];

        foreach ($headings as $index => $heading) {
            if ($index === $rollColumn || $heading === '' || self::isIgnoredHeading($heading)) {
                continue;
            }

            ['title' => $title, 'total' => $total, 'date' => $date, 'badDate' => $badDate] = self::parseHeading($heading);

            if ($badDate !== null) {
                $sheet['skipped'][] = "{$title}: “{$badDate}” is not a date (use day-month-year), so it is imported without one.";
            }

            if (isset($seen[self::key($title)])) {
                $sheet['skipped'][] = "“{$heading}”: a second column with this name.";

                continue;
            }

            $seen[self::key($title)] = true;
            $existing = $activities->get(self::key($title));

            // An exam by the name it has in the marks scheme ("Sessional test CLO 1").
            [$namedExam, $clo] = $existing === null ? $this->namedExam($title, $assessments) : [null, ''];

            if ($namedExam !== null) {
                $this->examColumn('', $clo, $total, $date, $heading, $index, collect([$namedExam]), $sheet, $examColumns);

                continue;
            }

            if ($existing === null && preg_match('/^(mid|final)[\s-]*(?:term)?\s*(?:exam(?:ination)?|paper)?\s*[-:]?\s*(CLO[\s-]*\d+|Q(?:uestion)?[\s.-]*\d+)?$/i', $title, $match)) {
                $this->examColumn(mb_strtolower($match[1]), $match[2] ?? '', $total, $date, $heading, $index, $assessments, $sheet, $examColumns);

                continue;
            }

            if ($existing === null && ($total === null || ! $createMissing)) {
                $sheet['skipped'][] = "“{$heading}”: no activity is called “{$title}”".($total === null ? '; to add it, put its total in the heading, e.g. “'.$title.' (T.M: 10)”.' : '.');

                continue;
            }

            $activityColumns[$index] = [
                'activity' => $existing,
                'title' => $existing->title ?? mb_substr($title, 0, 255),
                'total' => $total ?? (float) $existing->total_marks,
                'date' => $date,
            ];
        }

        foreach ($examColumns as $key => $exam) {
            $isPerClo = collect($exam['columns'])->contains(fn (array $column): bool => $column['name'] !== null);

            if ($isPerClo) {
                // The CLOs add up to the total, so a separate total column isn't needed.
                $examColumns[$key]['columns'] = array_filter($exam['columns'], fn (array $column): bool => $column['name'] !== null);
            }
        }

        return [$activityColumns, $examColumns];
    }

    /**
     * @param  Collection<int, CourseAssessment>  $assessments
     * @return array{0: CourseAssessment|null, 1: string} the exam and "CLO 1", or an empty string
     */
    private function namedExam(string $title, Collection $assessments): array
    {
        foreach ($assessments->filter->isExam() as $exam) {
            if (preg_match('/^'.preg_quote(self::key($exam->name), '/').'\s*(CLO[\s-]*\d+)?$/iu', self::key($title), $match)) {
                return [$exam, $match[1] ?? ''];
            }
        }

        return [null, ''];
    }

    /**
     * `$exam` is "mid" or "final", or empty when `$assessments` holds just the exam.
     *
     * @param  Collection<int, CourseAssessment>  $assessments
     * @param  array<string, mixed>  $sheet
     * @param  array<string, array<string, mixed>>  $examColumns
     */
    private function examColumn(string $exam, string $part, ?float $total, ?string $date, string $heading, int $index, Collection $assessments, array &$sheet, array &$examColumns): void
    {
        if (preg_match('/^Q/i', $part)) {
            $sheet['skipped'][] = "“{$heading}”: marks per question aren't kept, only per CLO and in total.";

            return;
        }

        $assessment = $assessments->first(fn (CourseAssessment $assessment): bool => $assessment->isExam() && preg_match('/\b'.$exam.'/i', $assessment->name) === 1);

        if ($assessment === null && $assessments->isNotEmpty()) {
            $sheet['skipped'][] = "“{$heading}”: your marks scheme has no ".self::EXAMS[$exam].' exam. Add it on the Results tab, then upload the sheet again.';

            return;
        }

        $name = $assessment->name ?? self::EXAMS[$exam];
        $clo = $part === '' ? null : 'CLO '.preg_replace('/\D+/', '', $part);

        if ($total === null && ($clo !== null || $assessment === null)) {
            $sheet['skipped'][] = "“{$heading}”: put its total in the heading, e.g. “(T.M: 50)”.";

            return;
        }

        // "Mid" and "Midterm" columns are the same exam.
        $exam = $assessment === null ? $exam : 'id:'.$assessment->id;
        $examColumns[$exam] ??= ['assessment' => $assessment, 'name' => $name, 'columns' => []];
        $examColumns[$exam]['date'] ??= $date;
        $examColumns[$exam]['columns'][$index] = ['name' => $clo, 'out_of' => $total ?? (float) $assessment->out_of];
    }

    /**
     * The rows of students on the roster who haven't dropped, and of new ones who can be added (a roll number listed
     * twice counts from its last row).
     *
     * @param  array<int, list<string>>  $rows
     * @param  array<string, mixed>  $sheet
     * @return array<int|string, array{entry: CourseRosterEntry, row: list<string>}>
     */
    private function studentRows(Course $course, array $rows, int $rollColumn, ?int $nameColumn, array &$sheet): array
    {
        $entries = $course->rosterEntries()->get()->keyBy('roll_number');
        $emails = $this->roster->universityEmails($course);
        $students = [];

        foreach ($rows as $row) {
            $roll = CourseRosterEntry::normalizeRollNumber((string) ($row[$rollColumn] ?? ''));
            $entry = $entries->get($roll);

            if ($roll === '') {
                continue;
            }

            if ($entry === null && CourseRosterEntry::looksLikeRollNumber($roll)) {
                $new = ['name' => mb_substr(Str::squish((string) ($nameColumn === null ? '' : ($row[$nameColumn] ?? ''))) ?: $roll, 0, CourseRosterEntry::NAME_MAX), 'email' => $emails($roll)];
                $sheet['newStudents'][$roll] = $new;
                $students[self::NEW_STUDENT.$roll] = ['entry' => new CourseRosterEntry(['roll_number' => $roll] + $new), 'row' => $row];
            } elseif ($entry === null) {
                $sheet['unknown'][] = $roll;
            } elseif ($entry->isDropped()) {
                $sheet['dropped'][] = $roll;
            } else {
                $students[$entry->id] = ['entry' => $entry, 'row' => $row];
            }
        }

        $sheet['students'] = count($students) - count($sheet['newStudents']);
        $sheet['missing'] = $entries->reject(fn (CourseRosterEntry $entry): bool => $entry->isDropped() || isset($students[$entry->id]))->pluck('roll_number')->values()->all();

        return $students;
    }

    /**
     * @param  array{activity: CourseActivity|null, title: string, total: float, date: string|null}  $column
     * @param  array<int|string, array{entry: CourseRosterEntry, row: list<string>}>  $students
     * @param  array<string, mixed>  $sheet
     */
    private function readActivity(Course $course, array $column, int $index, array $students, bool $emptyIsAbsent, array &$sheet): void
    {
        $title = $column['title'];

        if (collect($students)->every(fn (array $student): bool => self::isEmptyCell($student['row'][$index] ?? ''))) {
            $sheet['skipped'][] = "{$title}: no marks in it yet.";

            return;
        }

        $existing = $column['activity'] === null ? [] : $this->marks->forEntries($column['activity'], collect($students)->pluck('entry'));
        $class = $column['date'] === null ? null : $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->whereDate('held_on', $column['date'])->first();
        $isToCome = $column['date'] !== null && CarbonImmutable::parse($column['date'])->gt(CarbonImmutable::today());
        $read = [
            'id' => $column['activity']?->id,
            'title' => $title,
            'total' => $column['total'],
            'old_total' => $column['activity'] !== null && abs((float) $column['activity']->total_marks - $column['total']) > 0.001 ? (float) $column['activity']->total_marks : null,
            'date' => $column['date'],
            'class_id' => $class?->id,
            'class' => $class?->timeLabel(),
            // No class that day (a lab handed in the day after): the instructor chooses one on the check page.
            ...$this->classChoice($course, $column, $class),
            'cells' => [], 'new' => 0, 'changed' => 0, 'absent' => 0,
        ];

        foreach ($students as $entryId => $student) {
            $roll = $student['entry']->roll_number;
            $submission = $existing[$entryId] ?? null;
            $cell = $this->cell($student['row'][$index] ?? '', $column['total'], $title, $roll, $sheet);

            if ($cell === null) {
                // Empty: absent, but marks already given and work handed in stay as they are.
                if (! $emptyIsAbsent || $isToCome || $submission !== null || ! self::isEmptyCell($student['row'][$index] ?? '')) {
                    continue;
                }

                $cell = ['marks' => 0.0, 'absent' => true, 'note' => null];
                $sheet['empty'][$title][] = $roll;
            }

            $read['cells'][$entryId] = $cell;
            $old = $submission?->status === SubmissionStatus::Graded ? $submission->obtained_marks : null;
            $this->compare($read, $sheet, "{$roll}, {$title}", $old, (bool) $submission?->is_absent, $submission?->absence_note, $cell);
        }

        $sheet['activities'][] = $read;
    }

    /**
     * The class to suggest for a date without one: the one the activity already has, or the last class in the two days
     * before. Nothing for assignments and projects, which are done at home.
     *
     * @param  array{activity: CourseActivity|null, title: string, date: string|null}  $column
     * @return array{suggested_class_id?: int|null}
     */
    private function classChoice(Course $course, array $column, ?CourseClassSession $class): array
    {
        $activity = $column['activity'] ?? new CourseActivity(['activity_type' => $column['title']]);

        if ($column['date'] === null || $class !== null || $activity->isTakeHome()) {
            return [];
        }

        $date = CarbonImmutable::parse($column['date']);

        return ['suggested_class_id' => $activity->course_class_session_id ?? $course->classSessions()
            ->where('status', ClassSessionStatus::Scheduled)
            ->whereDate('held_on', '<', $date->toDateString())
            ->whereDate('held_on', '>=', $date->subDays(2)->toDateString())
            ->reorder()->orderByDesc('held_on')->orderByDesc('starts_at')
            ->value('id')];
    }

    /**
     * @param  array{assessment: CourseAssessment|null, name: string, columns: array<int, array{name: string|null, out_of: float}>}  $exam
     * @param  array<int|string, array{entry: CourseRosterEntry, row: list<string>}>  $students
     * @param  array<string, mixed>  $sheet
     */
    private function readExam(array $exam, array $students, bool $emptyIsAbsent, array &$sheet): void
    {
        $indexes = array_keys($exam['columns']);
        $isEmptyFor = fn (array $student): bool => collect($indexes)->every(fn (int $index): bool => self::isEmptyCell($student['row'][$index] ?? ''));

        if (collect($students)->every($isEmptyFor)) {
            $sheet['skipped'][] = "{$exam['name']}: no marks in it yet.";

            return;
        }

        $existing = $exam['assessment']?->examMarks()->get()->keyBy('course_roster_entry_id') ?? collect();
        $total = (float) array_sum(array_column($exam['columns'], 'out_of'));
        $oldTotal = $exam['assessment'] !== null ? (float) $exam['assessment']->out_of : null;
        $read = [
            'id' => $exam['assessment']?->id,
            'name' => $exam['name'],
            'total' => $total,
            'date' => $exam['date'] ?? null,
            'old_total' => $oldTotal !== null && abs($oldTotal - $total) > 0.001 ? $oldTotal : null,
            'breakdown' => array_values(array_filter($exam['columns'], fn (array $column): bool => $column['name'] !== null)),
            'cells' => [], 'new' => 0, 'changed' => 0, 'absent' => 0,
        ];

        foreach ($students as $entryId => $student) {
            $roll = $student['entry']->roll_number;
            /** @var CourseExamMark|null $mark */
            $mark = $existing->get($entryId);

            if ($isEmptyFor($student)) {
                if (! $emptyIsAbsent || $mark !== null) {
                    continue;
                }

                $cell = ['marks' => 0.0, 'absent' => true, 'note' => null, 'parts' => []];
                $sheet['empty'][$exam['name']][] = $roll;
            } else {
                $cell = $this->examCell($exam, $student['row'], $roll, $sheet);

                if ($cell === null) {
                    continue;
                }
            }

            $read['cells'][$entryId] = $cell;
            $sameParts = $mark === null || $cell['absent'] || ($mark->breakdown ?? []) == $cell['parts'];
            $this->compare($read, $sheet, "{$roll}, {$exam['name']}", $mark?->obtained, (bool) $mark?->is_absent, $mark?->absence_note, $cell, $sameParts);
        }

        $sheet['exams'][] = $read;
    }

    /**
     * A student's exam marks added up over its CLOs; null when one of them can't be read.
     *
     * @param  array{name: string, columns: array<int, array{name: string|null, out_of: float}>}  $exam
     * @param  list<string>  $row
     * @param  array<string, mixed>  $sheet
     * @return array{marks: float, absent: bool, note: string|null, parts: array<string, float>}|null
     */
    private function examCell(array $exam, array $row, string $roll, array &$sheet): ?array
    {
        $parts = [];
        $marks = 0.0;
        $absences = 0;
        $note = null;

        foreach ($exam['columns'] as $index => $column) {
            $text = $row[$index] ?? '';
            $cell = $this->cell($text, $column['out_of'], trim($exam['name'].' '.$column['name']), $roll, $sheet);

            if ($cell === null && ! self::isEmptyCell($text)) {
                return null;
            }

            $absences += $cell === null || $cell['absent'] ? 1 : 0;
            $marks += $cell['marks'] ?? 0.0;
            $note ??= $cell['note'] ?? null;

            if ($column['name'] !== null) {
                $parts[$column['name']] = $cell['marks'] ?? 0.0;
            }
        }

        $isAbsent = $absences === count($exam['columns']);

        return ['marks' => round($marks, 2), 'absent' => $isAbsent, 'note' => $isAbsent ? $note : null, 'parts' => $isAbsent ? [] : $parts];
    }

    /**
     * Reads a cell; null when it is empty or can't be read (then it is listed).
     *
     * @param  array<string, mixed>  $sheet
     * @return array{marks: float, absent: bool, note: string|null}|null
     */
    private function cell(string $text, float $total, string $title, string $roll, array &$sheet): ?array
    {
        $text = trim($text);

        if (self::isEmptyCell($text)) {
            return null;
        }

        if (is_numeric($text) && (float) $text >= 0 && (float) $text <= $total) {
            return ['marks' => round((float) $text, 2), 'absent' => false, 'note' => null];
        }

        if (preg_match(self::WORDS, $text)) {
            $note = self::absenceNote($text);

            if ($note !== null) {
                $sheet['words'][$note][] = "{$roll} ({$title})";
            }

            return ['marks' => 0.0, 'absent' => true, 'note' => $note];
        }

        $sheet['unclear'][] = "{$roll}, {$title}: “{$text}” is not a mark from 0 to ".CourseAssessment::number($total);

        return null;
    }

    /**
     * Counts a cell as new, changed or the same, and lists the change.
     *
     * @param  array<string, mixed>  $read
     * @param  array<string, mixed>  $sheet
     * @param  array{marks: float, absent: bool, note: string|null}  $cell
     */
    private function compare(array &$read, array &$sheet, string $label, string|float|null $old, bool $wasAbsent, ?string $oldNote, array $cell, bool $sameParts = true): void
    {
        $read['absent'] += $cell['absent'] ? 1 : 0;

        if ($old === null) {
            $read['new']++;
        } elseif (! self::sameMark($old, $wasAbsent, $oldNote, $cell) || ! $sameParts) {
            $read['changed']++;
            $label .= ': '.self::markLabel((float) $old, $wasAbsent, $oldNote).' → '.self::markLabel($cell['marks'], $cell['absent'], $cell['note'] ?? $oldNote);
            $sheet['changes'][] = $label.(self::sameMark($old, $wasAbsent, $oldNote, $cell) ? ' (marks per CLO)' : '');
        }
    }

    /**
     * Students with no mark in any activity of the sheet: they may have dropped.
     *
     * @param  array<int|string, array{entry: CourseRosterEntry, row: list<string>}>  $students
     * @param  array<string, mixed>  $sheet
     */
    private function listStudentsWithoutMarks(array $students, array &$sheet): void
    {
        if (count($sheet['activities']) < 2) {
            return;
        }

        foreach ($students as $entryId => $student) {
            $hasMark = collect($sheet['activities'])->contains(fn (array $activity): bool => isset($activity['cells'][$entryId]) && ! $activity['cells'][$entryId]['absent']);

            if (! $hasMark) {
                $sheet['noMarks'][] = $student['entry']->roll_number.' '.$student['entry']->name;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $column
     * @param  array{marks: int, created: list<string>, hidden: bool}  $result
     */
    private function saveActivity(Course $course, array $column, array &$result): CourseActivity
    {
        $activity = $course->activities()->find($column['id'])
            ?? $course->activities()->get()->first(fn (CourseActivity $activity): bool => self::key($activity->title) === self::key($column['title']));

        if ($activity === null) {
            $activity = $this->marks->newActivity($course, $column['title'], $column['total']);
            $result['created'][] = $activity->title;
        }

        $activity->total_marks = $column['total'];

        $classId = $activity->isTakeHome() ? null : CourseClassSession::query()->whereBelongsTo($course)->find($column['class_id'])?->id;
        $isClassChosen = $column['class_chosen'] ?? false;

        // The sheet's date is when it was held; work handed in online keeps the due time it was set with.
        if ($column['date'] !== null && ! $activity->requires_submission && $activity->submission_link === null) {
            $date = CarbonImmutable::parse($column['date']);

            $isDueThatDay = ! $activity->wasRecentlyCreated && (bool) $activity->due_at?->isSameDay($date);
            $isHeldThatDay = ! $activity->wasRecentlyCreated && (bool) $activity->classSession?->held_on->isSameDay($date);

            // A date it already has (e.g. from a downloaded sheet) keeps its class and due time.
            if ($isDueThatDay || $isHeldThatDay) {
                $activity->course_class_session_id ??= $classId;
            } else {
                $activity->course_class_session_id = $classId;
                $activity->due_at = $date->isToday() ? now()->subMinute() : $date->setTime(12, 0);
            }
        }

        if ($isClassChosen) {
            $activity->course_class_session_id = $classId;
        }

        $activity->save();

        return $activity;
    }

    /**
     * @param  array<string, mixed>  $exam
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @param  array{marks: int, created: list<string>, hidden: bool}  $result
     */
    private function saveExam(Course $course, array $exam, Collection $entries, array &$result): void
    {
        $assessment = $course->assessments()->find($exam['id'])
            ?? $course->assessments()->get()->first(fn (CourseAssessment $assessment): bool => $assessment->isExam() && $assessment->name === $exam['name']);

        if ($assessment === null) {
            return;
        }

        $existing = $assessment->examMarks()->get()->keyBy('course_roster_entry_id');

        $assessment->forceFill([
            'out_of' => $exam['total'],
            'held_on' => $exam['date'] ?? $assessment->held_on,
            'breakdown' => $exam['breakdown'] ?: null,
            'marks_hidden' => $assessment->marks_hidden || $existing->isEmpty(),
        ])->save();

        foreach ($exam['cells'] as $entryId => $cell) {
            $mark = $existing->get($entryId);
            $parts = $cell['parts'] ?: null;

            if (! $entries->has($entryId) || ($mark !== null && self::sameMark($mark->obtained, $mark->is_absent, $mark->absence_note, $cell) && $mark->breakdown == $parts)) {
                continue;
            }

            ($mark ?? new CourseExamMark)->forceFill([
                'course_assessment_id' => $assessment->id,
                'course_roster_entry_id' => $entryId,
                'obtained' => $cell['marks'],
                'is_absent' => $cell['absent'],
                'absence_note' => $cell['absent'] ? ($cell['note'] ?? $mark?->absence_note) : null,
                'breakdown' => $parts,
            ])->save();
            $result['marks']++;
        }

        $result['hidden'] = $result['hidden'] || $assessment->marks_hidden;
    }

    /**
     * A plain "Absent" keeps the comment already saved, so it is not a change.
     *
     * @param  array{marks: float, absent: bool, note: string|null}  $cell
     */
    private static function sameMark(string|float|null $old, bool $wasAbsent, ?string $oldNote, array $cell): bool
    {
        return $old !== null && abs((float) $old - $cell['marks']) < 0.001 && $wasAbsent === $cell['absent']
            && ($cell['note'] === null || $cell['note'] === $oldNote);
    }

    private static function markLabel(float $marks, bool $isAbsent, ?string $note): string
    {
        return $isAbsent ? 'Absent'.($note === null ? '' : " ({$note})") : CourseAssessment::number($marks);
    }

    /**
     * The comment of an absence: "SSI Visit" → SSI Visit, "Absent (ill)" → ill, "Absent" → null.
     */
    private static function absenceNote(string $text): ?string
    {
        $note = (string) preg_replace('/^(?:absent|abs|a(?=\.?\s*(?:[-:–—(]|$)))(?!\p{L})\.?[\s:,–—-]*/iu', '', Str::squish($text));

        if (preg_match('/^\((.*)\)$/u', $note, $match)) {
            $note = trim($match[1]);
        }

        return $note === '' ? null : mb_substr($note, 0, 255);
    }

    /**
     * Whether an absence's comment, alone in a cell, is read back as the same comment.
     */
    public static function readsAsComment(string $note): bool
    {
        return preg_match(self::WORDS, $note) === 1 && self::absenceNote($note) === $note;
    }

    private static function isEmptyCell(string $text): bool
    {
        return in_array(trim($text), ['', '-', '–', '—'], true);
    }

    private static function key(string $title): string
    {
        return mb_strtolower(Str::squish($title));
    }

    /**
     * "Quiz 3 (T.M: 25) - Date: 06-10-2026" → Quiz 3, 25, 2026-10-06; "Quiz 3 (25)" → Quiz 3, 25; "Quiz 3" → Quiz 3.
     *
     * @return array{title: string, total: float|null, date: string|null, badDate: string|null}
     */
    private static function parseHeading(string $heading): array
    {
        $title = Str::squish($heading);
        $total = null;
        $date = null;
        $badDate = null;

        if (preg_match('/^(.+?)[\s,;:–—-]*(?:\(\s*)?(?:(?:held\s*on|date|on)\s*[:=]?\s*)?\b(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})\s*\)?$/iu', $title, $match)) {
            $title = $match[1];
            $year = strlen($match[4]) === 2 ? 2000 + (int) $match[4] : (int) $match[4];

            if (checkdate((int) $match[3], (int) $match[2], $year)) {
                $date = sprintf('%04d-%02d-%02d', $year, $match[3], $match[2]);
            } else {
                $badDate = "{$match[2]}-{$match[3]}-{$match[4]}";
            }
        }

        if (preg_match('/^(.+?)\s*[\(\[]\s*(?:(?:t\.?\s*m\.?|total(?:\s*marks)?|marks|out\s*of)\s*[:=]?\s*)?(\d+(?:\.\d+)?)\s*(?:marks)?\s*[\)\]]$/iu', $title, $match) && (float) $match[2] > 0) {
            $title = $match[1];
            $total = (float) $match[2];
        }

        return ['title' => Str::squish($title), 'total' => $total, 'date' => $date, 'badDate' => $badDate];
    }

    private static function isIgnoredHeading(string $heading): bool
    {
        return (bool) preg_match('/^(sr\.?|s\.?\s*no\.?|sr\.?\s*no\.?|serial|#|name|student\s*name|email|e-mail|total|sessional|percentage|%|grade|remarks?)(\W|$)/i', Str::squish($heading));
    }
}
