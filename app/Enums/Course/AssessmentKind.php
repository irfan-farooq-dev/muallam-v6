<?php

namespace App\Enums\Course;

/**
 * A part of a course's marks scheme: a sessional category made of the course's activities of one type
 * (Assignment, Quiz, Lab...) or of its online quizzes (Quizzes tab), or an exam whose marks the instructor
 * enters (Midterm, Final).
 */
enum AssessmentKind: string
{
    case Activities = 'activities';
    case OnlineQuizzes = 'quizzes';
    case Exam = 'exam';

    public function label(): string
    {
        return match ($this) {
            self::Activities => 'Sessional (activities)',
            self::OnlineQuizzes => 'Sessional (online quizzes)',
            self::Exam => 'Exam',
        };
    }

    /**
     * Part of the sessional subtotal.
     */
    public function isSessional(): bool
    {
        return $this !== self::Exam;
    }
}
