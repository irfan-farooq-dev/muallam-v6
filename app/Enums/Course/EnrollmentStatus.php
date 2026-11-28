<?php

namespace App\Enums\Course;

/**
 * A student's place in a course. Free courses approve at once; paid ones wait for the instructor or an admin.
 * "Cancelled" is set for everyone when the course itself is cancelled.
 */
enum EnrollmentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Dropped = 'dropped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for approval',
            self::Approved => 'Enrolled',
            self::Rejected => 'Not accepted',
            self::Dropped => 'Left the course',
            self::Cancelled => 'Course cancelled',
        };
    }
}
