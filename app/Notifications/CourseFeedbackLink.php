<?php

namespace App\Notifications;

use App\Models\Course\Course;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailed to a student without an account who asked to give feedback: their personal link to the form, which also
 * proves that the email address is theirs.
 */
class CourseFeedbackLink extends Notification
{
    public function __construct(public Course $course, public string $url, public int $days) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your feedback on {$this->course->title}")
            ->greeting('Hello,')
            ->line("Use this link to give your feedback on {$this->course->title}, taught by {$this->course->instructor->name}. It takes about 3 minutes.")
            ->action('Give feedback', $this->url)
            ->line("The link is personal, works once and expires in {$this->days} days. Please do not forward it.")
            ->line("If you didn't ask for this, you can ignore this email.");
    }
}
