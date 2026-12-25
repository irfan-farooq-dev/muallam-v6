<?php

namespace App\Notifications;

use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailed to a student by their instructor: their marks so far, with the full marks sheet attached as a PDF.
 */
class StudentMarksSheetNotification extends Notification
{
    /**
     * @param  list<string>  $summary
     */
    public function __construct(
        public Course $course,
        public CourseRosterEntry $entry,
        public array $summary,
        private string $pdf,
        public string $fileName,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Your marks in '.$this->course->title)
            ->greeting("Hi {$this->entry->name},")
            ->line("Here are your marks so far in {$this->course->title} ({$this->entry->roll_number}).");

        foreach ($this->summary as $line) {
            $message->line($line);
        }

        return $message
            ->line('The attached PDF lists every quiz, lab, assignment and exam.')
            ->line("If something looks wrong, tell your teacher, {$this->course->instructor->name}.")
            ->attachData($this->pdf, $this->fileName, ['mime' => 'application/pdf']);
    }
}
