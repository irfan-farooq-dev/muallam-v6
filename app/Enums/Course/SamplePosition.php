<?php

namespace App\Enums\Course;

/**
 * Which sample paper of an activity: the best one, one near the class average, or the lowest.
 */
enum SamplePosition: string
{
    case Highest = 'highest';
    case Average = 'average';
    case Lowest = 'lowest';

    public function label(): string
    {
        return match ($this) {
            self::Highest => 'Highest',
            self::Average => 'Average',
            self::Lowest => 'Lowest',
        };
    }
}
