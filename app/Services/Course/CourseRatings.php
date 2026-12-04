<?php

namespace App\Services\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\User;

/**
 * Course reviews: who may write one, and the course's average of visible reviews (stored on the course so lists can
 * show it without counting).
 */
class CourseRatings
{
    /**
     * Approved students may review once they've started: a lesson marked as done or a finished course (self-paced),
     * or classes under way (instructor-led). Instructors can't review their own course.
     */
    public function canReview(?User $user, Course $course): bool
    {
        if ($user === null || $course->isTaughtBy($user)) {
            return false;
        }

        $enrollment = $course->enrollments()->whereBelongsTo($user)->where('status', EnrollmentStatus::Approved)->first();

        if ($enrollment === null) {
            return false;
        }

        if ($enrollment->completed_at !== null) {
            return true;
        }

        return $course->isSelfPaced()
            ? $enrollment->progress()->exists()
            : in_array($course->status, [CourseStatus::InProgress, CourseStatus::Completed], true);
    }

    public function refresh(Course $course): void
    {
        $visible = $course->reviews()->visible();

        $course->forceFill([
            'rating_count' => $count = $visible->count(),
            'rating_average' => $count > 0 ? round((float) $course->reviews()->visible()->avg('rating'), 2) : null,
        ])->saveQuietly();
    }
}
