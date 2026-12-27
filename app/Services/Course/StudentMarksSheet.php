<?php

namespace App\Services\Course;

use App\Enums\Course\MarksEmailStatus;
use App\Jobs\EmailMarksSheet;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseRosterEntry;
use App\Notifications\StudentMarksSheetNotification;
use App\Services\Pdf\MarksSheetPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * One student's marks sheet: every part of the marks scheme with its marks, the total and their attendance, as a
 * page for the instructor, a PDF, and an email to the student. It holds all marks, also those hidden on the site,
 * except in the PDF students download themselves.
 */
class StudentMarksSheet
{
    public function __construct(private CourseResults $results, private CourseAttendance $attendance, private MarksSheetPdf $pdf) {}

    /**
     * `result` is null while the course has no marks scheme. `$forStudent` leaves out marks not shown to students yet.
     *
     * @return array{course: Course, entry: CourseRosterEntry, result: array<string, mixed>|null, attendance: array<string, mixed>}
     */
    public function for(Course $course, CourseRosterEntry $entry, bool $forStudent = false): array
    {
        return [
            'course' => $course,
            'entry' => $entry,
            'result' => $this->results->forEntry($course, $entry, $forStudent),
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

    public function pdf(Course $course, CourseRosterEntry $entry, bool $forStudent = false): string
    {
        return $this->pdf->render($this->for($course, $entry, $forStudent));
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

        $entry->forceFill(['marks_email_status' => MarksEmailStatus::Sent, 'marks_emailed_at' => now()])->save();
    }

    /**
     * Puts every student's sheet in the queue (or only those that failed) and returns how many. Students without
     * marks or an email address, and dropped ones, are left out.
     */
    public function emailAll(Course $course, bool $onlyFailed = false): int
    {
        $entries = $this->emailOverview($course)['ready']
            ->when($onlyFailed, fn (Collection $ready): Collection => $ready->where('marks_email_status', MarksEmailStatus::Failed));

        DB::transaction(function () use ($course, $entries): void {
            foreach ($entries as $entry) {
                $entry->forceFill(['marks_email_status' => MarksEmailStatus::Queued])->save();
                EmailMarksSheet::dispatch($course->withoutRelations(), $entry->withoutRelations());
            }
        });

        return $entries->count();
    }

    /**
     * Takes back what is still waiting to be sent; the queued jobs then do nothing.
     */
    public function stopEmails(Course $course): int
    {
        $queued = fn () => $course->rosterEntries()->where('marks_email_status', MarksEmailStatus::Queued);
        $count = $queued()->count();
        $queued()->whereNotNull('marks_emailed_at')->update(['marks_email_status' => MarksEmailStatus::Sent]);
        $queued()->update(['marks_email_status' => null]);

        return $count;
    }

    /**
     * Who can be emailed, who is left out and why, and how far the sending is.
     *
     * @param  list<array{entry: CourseRosterEntry, total: float|null}>|null  $rows  the result sheet's rows, when already read
     * @return array{ready: Collection<int, CourseRosterEntry>, withoutEmail: Collection<int, CourseRosterEntry>, withoutMarks: Collection<int, CourseRosterEntry>, queued: Collection<int, CourseRosterEntry>, sent: Collection<int, CourseRosterEntry>, failed: Collection<int, CourseRosterEntry>}
     */
    public function emailOverview(Course $course, ?array $rows = null): array
    {
        $totals = collect($rows ?? $this->results->sheet($course)['rows'])->mapWithKeys(fn (array $row): array => [$row['entry']->id => $row['total']]);
        $students = $course->rosterEntries()->with('user')->whereNull('dropped_on')->get()->toBase();
        [$marked, $withoutMarks] = $students->partition(fn (CourseRosterEntry $entry): bool => $totals->get($entry->id) !== null);
        [$ready, $withoutEmail] = $marked->partition(fn (CourseRosterEntry $entry): bool => $this->recipient($entry) !== null);

        return [
            'ready' => $ready,
            'withoutEmail' => $withoutEmail,
            'withoutMarks' => $withoutMarks,
            'queued' => $students->where('marks_email_status', MarksEmailStatus::Queued),
            'sent' => $students->where('marks_email_status', MarksEmailStatus::Sent),
            'failed' => $students->where('marks_email_status', MarksEmailStatus::Failed),
        ];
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
