<?php

namespace App\Enums\Course;

/**
 * How a course is taught. Instructor-led: dates, a class that starts together, live sessions.
 * Self-paced: always open, each student starts any time and moves through recorded lessons at their own speed.
 */
enum CourseDeliveryMode: string
{
    case InstructorLed = 'instructor_led';
    case SelfPaced = 'self_paced';

    public function label(): string
    {
        return match ($this) {
            self::InstructorLed => 'Instructor-led',
            self::SelfPaced => 'Self-paced',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InstructorLed => 'A class with a start date: students join, then learn together with live sessions.',
            self::SelfPaced => 'Always open: each student starts any time and works through the lessons at their own speed.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::InstructorLed => 'bi-people',
            self::SelfPaced => 'bi-play-btn',
        };
    }
}
