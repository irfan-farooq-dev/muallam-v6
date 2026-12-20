<?php

namespace App\Enums\Course;

/**
 * A student's mark for one class. "NA" is not stored: it is shown for students dropped on or before the class day.
 */
enum AttendanceMark: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Leave = 'leave';

    /**
     * The letter on attendance sheets: P, A, L.
     */
    public function code(): string
    {
        return match ($this) {
            self::Present => 'P',
            self::Absent => 'A',
            self::Leave => 'L',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Present',
            self::Absent => 'Absent',
            self::Leave => 'Leave',
        };
    }

    /**
     * Only present counts: a student on leave was not in class and counts as absent (as on the university portal).
     */
    public function countsAsPresent(): bool
    {
        return $this === self::Present;
    }

    public function tone(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Absent => 'danger',
            self::Leave => 'warning',
        };
    }
}
