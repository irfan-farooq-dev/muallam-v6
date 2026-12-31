<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\User;

/**
 * The classroom's pages a member can open, for the buttons at the top of each of them: Lessons, Schedule,
 * Attendance, Marks, Q&A and Feedback (while it is open and they haven't answered).
 */
class ClassroomPages
{
    public function __construct(private readonly FeedbackCollector $feedback) {}

    /**
     * @return list<array{key: string, label: string, icon: string, url: string}>
     */
    public function for(Course $course, User $user): array
    {
        $hasClasses = ! $course->isSelfPaced();

        return array_values(array_filter([
            ['key' => 'lessons', 'label' => 'Lessons', 'icon' => 'bi-journal-text', 'url' => route('classroom.show', $course)],
            $hasClasses && $course->classSessions()->exists()
                ? ['key' => 'schedule', 'label' => 'Schedule', 'icon' => 'bi-calendar-week', 'url' => route('classroom.schedule', $course)] : null,
            $hasClasses && $course->rosterEntries()->exists()
                ? ['key' => 'attendance', 'label' => 'Attendance', 'icon' => 'bi-person-check', 'url' => route('classroom.attendance', $course)] : null,
            $this->showsMarks($course, $user)
                ? ['key' => 'marks', 'label' => 'Marks', 'icon' => 'bi-award', 'url' => route('classroom.marks', $course)] : null,
            ['key' => 'questions', 'label' => 'Q&A', 'icon' => 'bi-chat-square-text', 'url' => route('classroom.questions.index', $course)],
            $this->feedback->isWaitingFor($course, $user)
                ? ['key' => 'feedback', 'label' => 'Give feedback', 'icon' => 'bi-chat-heart', 'url' => route('classroom.feedback', $course)] : null,
        ]));
    }

    /**
     * Whether the member is on the roster and the instructor shows students their marks.
     */
    public function showsMarks(Course $course, User $user): bool
    {
        return ! $course->isSelfPaced() && $course->results_visible && $course->assessments()->exists()
            && $course->rosterEntries()->whereBelongsTo($user)->exists();
    }
}
