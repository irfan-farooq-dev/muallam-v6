<?php

namespace App\Jobs;

use App\Enums\Course\MarksEmailStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use App\Services\Course\StudentMarksSheet;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Emails one student their marks sheet, after "Email to all students". The scheduler works through this queue a few
 * at a time (routes/console.php), as the host has no queue worker and limits how fast mail may go out.
 */
class EmailMarksSheet implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'marks-emails';

    public int $tries = 3;

    public int $backoff = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Course $course, public CourseRosterEntry $entry)
    {
        $this->onConnection('database')->onQueue(self::QUEUE);
    }

    public function handle(StudentMarksSheet $sheets): void
    {
        // Stopped, already sent, or dropped meanwhile.
        if ($this->entry->marks_email_status !== MarksEmailStatus::Queued || $this->entry->isDropped()) {
            return;
        }

        $email = $sheets->recipient($this->entry);

        if ($email === null || ! $this->course->assessments()->exists()) {
            $this->failed(null);

            return;
        }

        $sheets->email($this->course, $this->entry, $email);
    }

    public function failed(?Throwable $exception): void
    {
        CourseRosterEntry::query()->whereKey($this->entry->getKey())->where('marks_email_status', MarksEmailStatus::Queued)
            ->update(['marks_email_status' => MarksEmailStatus::Failed]);
    }
}
