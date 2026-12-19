<?php

namespace App\Enums\Course;

/**
 * A student's mark for one class. "NA" is not stored: it is shown for students dropped on or before the class day.
 */
enum AttendanceMark: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';

    /**
     * The letter on attendance sheets: P, A, L.
     */
    public function code(): string
    {
        return match ($this) {
            self::Present => 'P',
            self::Absent => 'A',
            self::Late => 'L',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Present',
            self::Absent => 'Absent',
            self::Late => 'Late',
        };
    }

    /**
     * Late students were in class: they count as present.
     */
    public function countsAsPresent(): bool
    {
        return $this !== self::Absent;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Absent => 'danger',
            self::Late => 'warning',
        };
    }
}
