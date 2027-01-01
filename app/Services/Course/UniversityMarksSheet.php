<?php

namespace App\Services\Course;

use App\Enums\Course\AssessmentKind;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The class's marks in the layout of the university CMS's data entry sheet: Roll No., Name, the exams (one column per
 * CLO), then the sessional parts as numbered entries: "Quiz 1(20)", "Lab 1(10)".
 *
 * The CMS has the same entries for the whole class, while on Muallam a different best 5 of 7 quizzes, with different
 * totals, can count for each student. So a part has one of two layouts, with every entry scaled to the same total:
 * - separate: one column per item that counts, holding each student's own counted items in the order they were held;
 * - together: one column for the whole part.
 * Either way the CMS works out the same sessional marks as Muallam (apart from rounding to 2 decimals).
 */
class UniversityMarksSheet
{
    public const OUT_OF_MAX = 1000;

    public function __construct(private readonly CourseResults $results) {}

    /**
     * Absences are 0. A mark that doesn't exist yet is null and counted in `missing`. Dropped students are left out.
     *
     * @param  array<int|string, mixed>  $layouts  part id => "separate" or "together"; anything else gives the default
     * @param  array<int|string, mixed>  $outOf  part id => the total of each of its columns
     * @param  array<int|string, mixed>  $leaveOut  roll number groups (see rollGroup()) that are not in this CMS sheet
     * @return array{
     *     groups: array<string, array{count: int, included: bool}>,
     *     columns: list<array{heading: string, worth: float}>,
     *     parts: list<array{part: CourseAssessment, separate: bool, canSeparate: bool, count: int, outOf: float}>,
     *     rows: list<array{roll: string, name: string, cells: list<array{value: float|null, source: string}>, sessional: float|null}>,
     *     missing: int,
     *     sessionalWeight: float
     * }
     */
    public function sheet(Course $course, array $layouts = [], array $outOf = [], array $leaveOut = []): array
    {
        $result = $this->results->sheet($course);
        $current = collect($result['rows'])->reject(fn (array $row): bool => $row['entry']->isDropped());
        $groups = $current->countBy(fn (array $row): string => self::rollGroup($row['entry']->roll_number))
            ->map(fn (int $count, string $group): array => ['count' => $count, 'included' => ! in_array($group, $leaveOut, true)])
            ->all();
        $students = $current->filter(fn (array $row): bool => $groups[self::rollGroup($row['entry']->roll_number)]['included'])->values();
        $columns = [];
        $parts = [];
        $cells = $students->map(fn (): array => [])->all();
        $numbers = [];

        foreach ($result['assessments']->filter->isExam() as $exam) {
            $marks = $students->map(fn (array $row): array => $row['parts'][$exam->id]);

            // An exam that is still to come has no columns.
            if ($marks->every(fn (array $mark): bool => $mark['score'] === null)) {
                continue;
            }

            array_push($columns, ...$this->examColumns($exam));

            foreach ($marks as $index => $mark) {
                array_push($cells[$index], ...$this->examCells($exam, $mark));
            }
        }

        foreach ($result['assessments']->filter->isSessional() as $part) {
            $items = $students->map(fn (array $row): array => array_values(array_filter($row['parts'][$part->id]['items'], fn (array $item): bool => $item['counted'])));
            $count = (int) $items->max(fn (array $counted): int => count($counted));

            if ($count === 0) {
                continue;
            }

            $layout = $this->layout($part, $students->flatMap(fn (array $row): array => $row['parts'][$part->id]['items']), $count, $layouts[$part->id] ?? null, $outOf[$part->id] ?? null);
            $parts[] = $layout;
            $label = $this->label($part);

            for ($column = 0; $column < $layout['count']; $column++) {
                $numbers[$label] = ($numbers[$label] ?? 0) + 1;
                $columns[] = ['heading' => "{$label} {$numbers[$label]}(".CourseAssessment::number($layout['outOf']).')', 'worth' => (float) $part->weight / $layout['count']];
            }

            foreach ($items as $index => $counted) {
                array_push($cells[$index], ...($layout['separate'] ? $this->separateCells($counted, $layout) : [$this->togetherCell($part, $counted, $layout['outOf'])]));
            }
        }

        return [
            'groups' => $groups,
            'columns' => $columns,
            'parts' => $parts,
            'rows' => $students->map(fn (array $row, int $index): array => [
                'roll' => $row['entry']->roll_number,
                'name' => $row['entry']->name,
                'cells' => $cells[$index],
                'sessional' => $row['sessional'],
            ])->all(),
            'missing' => collect($cells)->flatten(1)->whereNull('value')->count(),
            'sessionalWeight' => $result['sessionalWeight'],
        ];
    }

    /**
     * The sheet as rows for a file; a missing mark is an empty cell.
     *
     * @param  array{columns: list<array{heading: string, worth: float}>, rows: list<array{roll: string, name: string, cells: list<array{value: float|null, source: string}>, sessional: float|null}>}  $sheet
     * @return list<list<string|float>>
     */
    public static function fileRows(array $sheet): array
    {
        return [
            ['Roll No.', 'Name', ...array_column($sheet['columns'], 'heading')],
            ...array_map(fn (array $row): array => [$row['roll'], $row['name'], ...array_map(fn (array $cell): string|float => $cell['value'] ?? '', $row['cells'])], $sheet['rows']),
        ];
    }

    /**
     * "BITF23M" for BITF23M001: the programme and batch. The CMS lists those apart, also when they sit in one class.
     */
    public static function rollGroup(string $rollNumber): string
    {
        return (string) preg_replace('/\d+$/', '', $rollNumber);
    }

    /**
     * @return list<array{heading: string, worth: float}>
     */
    private function examColumns(CourseAssessment $exam): array
    {
        $worth = fn (float $outOf): float => $outOf / (float) $exam->out_of * (float) $exam->weight;

        if (! $exam->breakdown) {
            return [['heading' => $exam->name.'('.CourseAssessment::number((float) $exam->out_of).')', 'worth' => (float) $exam->weight]];
        }

        return array_map(fn (array $clo): array => [
            'heading' => "{$exam->name} {$clo['name']}(".CourseAssessment::number((float) $clo['out_of']).')',
            'worth' => $worth((float) $clo['out_of']),
        ], $exam->breakdown);
    }

    /**
     * @param  array{score: float|null, detail: string, items: list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>, obtained?: float|null}  $mark
     * @return list<array{value: float|null, source: string}>
     */
    private function examCells(CourseAssessment $exam, array $mark): array
    {
        if (! $exam->breakdown) {
            return [['value' => $mark['obtained'] ?? null, 'source' => $mark['detail']]];
        }

        if ($mark['items'] !== []) {
            return array_map(fn (array $item): array => ['value' => round($item['obtained'], 2), 'source' => $item['title']], $mark['items']);
        }

        // Absent is 0 in every CLO; a mark entered without its CLOs can't be split.
        $isZero = ($mark['obtained'] ?? null) === 0.0;

        return array_fill(0, count($exam->breakdown), [
            'value' => $isZero ? 0.0 : null,
            'source' => $isZero || $mark['score'] === null ? $mark['detail'] : $mark['detail'].', not entered per CLO',
        ]);
    }

    /**
     * Parts where only the best N count are separate by default, the others together.
     *
     * @param  Collection<int, array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>  $items
     * @return array{part: CourseAssessment, separate: bool, canSeparate: bool, count: int, outOf: float}
     */
    private function layout(CourseAssessment $part, Collection $items, int $count, mixed $layout, mixed $outOf): array
    {
        $totals = $items->countBy(fn (array $item): string => CourseAssessment::number($item['total']));
        // Counted by marks, items with different totals weigh differently, which equal columns can't show.
        $canSeparate = $count > 1 && (! $part->weigh_by_marks || $totals->count() === 1);
        $isSeparate = $canSeparate && ($layout === 'separate' || ($layout !== 'together' && $part->count_best !== null));
        $isValid = is_numeric($outOf) && round((float) $outOf, 2) > 0 && (float) $outOf <= self::OUT_OF_MAX;

        return [
            'part' => $part,
            'separate' => $isSeparate,
            'canSeparate' => $canSeparate,
            'count' => $isSeparate ? $count : 1,
            'outOf' => $isValid ? round((float) $outOf, 2) : (float) $totals->sortDesc()->keys()->first(),
        ];
    }

    /**
     * @param  list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>  $counted
     * @param  array{count: int, outOf: float}  $layout
     * @return list<array{value: float|null, source: string}>
     */
    private function separateCells(array $counted, array $layout): array
    {
        return array_map(fn (int $index): array => isset($counted[$index]) ? [
            'value' => round(min(1, $counted[$index]['obtained'] / $counted[$index]['total']) * $layout['outOf'], 2),
            'source' => self::source($counted[$index]),
        ] : ['value' => null, 'source' => 'not marked yet'], range(0, $layout['count'] - 1));
    }

    /**
     * @param  list<array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}>  $counted
     * @return array{value: float|null, source: string}
     */
    private function togetherCell(CourseAssessment $part, array $counted, float $outOf): array
    {
        if ($counted === []) {
            return ['value' => null, 'source' => 'not marked yet'];
        }

        return [
            'value' => round(CourseResults::fraction($part, $counted) * $outOf, 2),
            'source' => implode(', ', array_map(self::source(...), $counted)),
        ];
    }

    /**
     * "Quiz 3: 21.5 / 25".
     *
     * @param  array{title: string, obtained: float, total: float, absent: bool, note: string|null, counted: bool}  $item
     */
    private static function source(array $item): string
    {
        return $item['title'].': '.($item['absent'] ? 'absent' : CourseAssessment::number($item['obtained']).' / '.CourseAssessment::number($item['total']));
    }

    /**
     * "Quiz", "Lab": the activity type, or the part's name when it counts several types.
     */
    private function label(CourseAssessment $part): string
    {
        return match (true) {
            $part->kind === AssessmentKind::OnlineQuizzes => 'Quiz',
            str_contains((string) $part->activity_type, ',') => Str::singular($part->name),
            default => Str::ucfirst(Str::singular(Str::squish((string) $part->activity_type))),
        };
    }
}
