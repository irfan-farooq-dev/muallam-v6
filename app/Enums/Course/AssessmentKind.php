<?php

namespace App\Enums\Course;

/**
 * A part of a course's marks scheme: a sessional category made of the course's activities of one type
 * (Assignment, Quiz, Lab...), or an exam whose marks the instructor enters (Midterm, Final).
 */
enum AssessmentKind: string
{
    case Activities = 'activities';
    case Exam = 'exam';

    public function label(): string
    {
        return match ($this) {
            self::Activities => 'Sessional (activities)',
            self::Exam => 'Exam',
        };
    }
}
