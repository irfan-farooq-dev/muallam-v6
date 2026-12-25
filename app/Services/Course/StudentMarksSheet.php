<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseRosterEntry;
use App\Notifications\StudentMarksSheetNotification;
use App\Services\Pdf\MarksSheetPdf;
use Illuminate\Support\Facades\Notification;

/**
 * One student's marks sheet: every part of the marks scheme with its marks, the total and their attendance, as a
 * page for the instructor, a PDF, and an email to the student. It holds all marks, also those hidden on the site.
 */
class StudentMarksSheet
{
    public function __construct(private CourseResults $results, private CourseAttendance $attendance, private MarksSheetPdf $pdf) {}

    /**
     * `result` is null while the course has no marks scheme.
     *
     * @return array{course: Course, entry: CourseRosterEntry, result: array<string, mixed>|null, attendance: array<string, mixed>}
     */
    public function for(Course $course, CourseRosterEntry $entry): array
    {
        return [
            'course' => $course,
            'entry' => $entry,
            'result' => $this->results->forEntry($course, $entry),
            'attendance' => $this->attendance->forEntry($course, $entry)['row'],
        ];
    }

    /**
     * Where the student's sheet is sent: their account's verified email, else the email on the roster, else the
     * account's unverified one.
     */
    public function recipient(CourseRosterEntry $entry): ?string
    {
        $user = $entry->user;

        return $user?->hasVerifiedEmail() ? $user->email : ($entry->email ?? $user?->email);
    }

    public function pdf(Course $course, CourseRosterEntry $entry): string
    {
        return $this->pdf->render($this->for($course, $entry));
    }

    public function fileName(Course $course, CourseRosterEntry $entry): string
    {
        return str($entry->roll_number.' '.($course->code ?: $course->title).' marks')->slug()->limit(100, '').'.pdf';
    }

    /**
     * Sent straight away (the PDF is attached), so the instructor sees at once whether it went.
     */
    public function email(Course $course, CourseRosterEntry $entry, string $email): void
    {
        $sheet = $this->for($course, $entry);

        Notification::route('mail', $email)->notifyNow(new StudentMarksSheetNotification(
            $course,
            $entry,
            self::summary($sheet['result']),
            $this->pdf->render($sheet),
            $this->fileName($course, $entry),
        ));
    }

    /**
     * "Quizzes: 10.5 / 12.5" for each part, then the total.
     *
     * @param  array<string, mixed>  $result
     * @return list<string>
     */
    private static function summary(array $result): array
    {
        $line = fn (string $name, ?float $score, float $weight): string => $name.': '.($score === null ? 'not marked yet' : CourseAssessment::number($score).' / '.CourseAssessment::number($weight));

        return [
            ...$result['assessments']->map(fn (CourseAssessment $part): string => $line($part->name, $result['row']['parts'][$part->id]['score'], (float) $part->weight))->all(),
            $line('Total so far', $result['row']['total'], $result['weight']),
        ];
    }

    /**
     * "18 / 20", "Absent (SSI Visit)".
     *
     * @param  array{obtained: float, total: float, absent: bool, note: string|null}  $item
     */
    public static function itemMark(array $item): string
    {
        return $item['absent']
            ? 'Absent'.($item['note'] === null ? '' : ' ('.$item['note'].')')
            : CourseAssessment::number($item['obtained']).' / '.CourseAssessment::number($item['total']);
    }
}
