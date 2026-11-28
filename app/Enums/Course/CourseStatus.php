<?php

namespace App\Enums\Course;

/**
 * A course's life: drafted by its instructor, reviewed by an admin, then open for enrolment, running and finished.
 * "Cancelled" is used when too few students enrolled; "Archived" hides an old course.
 */
enum CourseStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Enrolling = 'enrolling';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::PendingReview => 'Waiting for review',
            self::Enrolling => 'Accepting enrolments',
            self::InProgress => 'Classes started',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Archived => 'Archived',
        };
    }

    /**
     * Statuses shown in the public course list and on public course pages.
     *
     * @return list<self>
     */
    public static function listed(): array
    {
        return [self::Enrolling, self::InProgress, self::Completed];
    }
}
