<?php

namespace App\Services\Course;

use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Database\Eloquent\Collection;

/**
 * All marks of a class in the layout MarksImport reads: Roll No., Name, the exams (one column per CLO), then one column
 * per activity with its total and date in the heading. Uploading the file again unchanged keeps every mark.
 */
class MarksExport
{
    public function __construct(private ActivityMarks $marks) {}

    /**
     * The headings, then one row per roster student (dropped ones too). Marks are numbers; an absence is "Absent" or its
     * comment; no mark is an empty cell.
     *
     * @return list<list<string|float>>
     */
    public function rows(Course $course): array
    {
        $entries = $course->rosterEntries()->get();
        $columns = [];

        foreach ($course->assessments()->with('examMarks')->get()->filter(fn (CourseAssessment $part): bool => $part->isExam() && $part->out_of > 0) as $exam) {
            array_push($columns, ...$this->examColumns($exam));
        }

        foreach ($course->activities()->with('classSession')->get()->filter(fn (CourseActivity $activity): bool => $activity->total_marks > 0) as $activity) {
            $columns[] = $this->activityColumn($activity, $entries);
        }

        return [
            ['Roll No.', 'Name', ...array_column($columns, 'heading')],
            ...$entries->map(fn (CourseRosterEntry $entry): array => [
                $entry->roll_number, $entry->name,
                ...array_map(fn (array $column): string|float => $column['cells'][$entry->id] ?? '', $columns),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array{heading: string, cells: array<int, string|float>}
     */
    private function activityColumn(CourseActivity $activity, Collection $entries): array
    {
        $date = $activity->classSession->held_on ?? $activity->due_at;

        return [
            'heading' => $activity->title.' (T.M: '.CourseAssessment::number((float) $activity->total_marks).')'.($date === null ? '' : ' - Date: '.$date->format('d-m-Y')),
            'cells' => collect($this->marks->forEntries($activity, $entries))
                ->filter(fn (ActivitySubmission $submission): bool => $submission->status === SubmissionStatus::Graded && $submission->obtained_marks !== null)
                ->map(fn (ActivitySubmission $submission): string|float => $submission->is_absent ? self::absence($submission->absence_note) : (float) $submission->obtained_marks)
                ->all(),
        ];
    }

    /**
     * One column per CLO, and the total when some marks were entered without CLOs (or the exam has none).
     *
     * @return list<array{heading: string, cells: array<int, string|float>}>
     */
    private function examColumns(CourseAssessment $exam): array
    {
        $marks = $exam->examMarks->keyBy('course_roster_entry_id');
        $date = $exam->held_on === null ? '' : ' - Date: '.$exam->held_on->format('d-m-Y');
        $columns = [];

        foreach ($exam->breakdown ?? [] as $clo) {
            $columns[] = [
                'heading' => "{$exam->name} {$clo['name']} (".CourseAssessment::number((float) $clo['out_of']).')'.($columns === [] ? $date : ''),
                'cells' => $marks->map(fn (CourseExamMark $mark): string|float => match (true) {
                    $mark->is_absent => self::absence($mark->absence_note),
                    $mark->breakdown === null => '',
                    default => (float) ($mark->breakdown[$clo['name']] ?? 0),
                })->all(),
            ];
        }

        if ($columns === [] || $marks->contains(fn (CourseExamMark $mark): bool => ! $mark->is_absent && $mark->breakdown === null)) {
            $columns[] = [
                'heading' => "{$exam->name} (T.M: ".CourseAssessment::number((float) $exam->out_of).')'.$date,
                'cells' => $marks->map(fn (CourseExamMark $mark): string|float => $mark->is_absent ? self::absence($mark->absence_note) : (float) $mark->obtained)->all(),
            ];
        }

        return $columns;
    }

    /**
     * "SSI Visit" as typed; "Absent (2 days ill)" when the comment alone would not be read back as one.
     */
    private static function absence(?string $note): string
    {
        return match (true) {
            $note === null => 'Absent',
            MarksImport::readsAsComment($note) => $note,
            default => "Absent ({$note})",
        };
    }
}
