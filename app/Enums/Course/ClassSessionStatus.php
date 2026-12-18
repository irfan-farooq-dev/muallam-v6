<?php

namespace App\Enums\Course;

/**
 * A class on a course's schedule: it takes place, or it was called off (a holiday, or by the instructor).
 */
enum ClassSessionStatus: string
{
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Cancelled => 'Cancelled',
        };
    }
}
