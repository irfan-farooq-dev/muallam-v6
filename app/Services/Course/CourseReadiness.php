<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Services\Payments\StripeCheckout;

/**
 * What a draft still needs before its instructor can send it for review. Saving a draft never requires these.
 */
class CourseReadiness
{
    /**
     * @return list<string> Missing items in plain words; empty when the course is ready.
     */
    public function missing(Course $course): array
    {
        return array_values(array_filter([
            $course->course_category_id === null || ! $course->category?->is_active ? 'Choose a category.' : null,
            blank($course->summary) ? 'Write a short summary (shown on the course card).' : null,
            blank($course->description) ? 'Describe the course: what students will learn and who it is for.' : null,
            $course->start_date === null && ! $course->isSelfPaced() ? 'Set a start date.' : null,
            // With card payments (Stripe) set up, paid courses can be bought without manual payment instructions.
            ! $course->is_free && blank($course->payment_instructions) && ! app(StripeCheckout::class)->isConfigured() ? 'Explain how students pay (payment instructions).' : null,
        ]));
    }

    public function isReady(Course $course): bool
    {
        return $this->missing($course) === [];
    }
}
