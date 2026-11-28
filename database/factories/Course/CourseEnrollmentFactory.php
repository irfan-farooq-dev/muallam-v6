<?php

namespace Database\Factories\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseEnrollment>
 */
class CourseEnrollmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'user_id' => User::factory(),
            'status' => EnrollmentStatus::Pending,
            'fee_paid' => 0,
            'currency' => null,
            'payment_reference' => null,
            'note' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => EnrollmentStatus::Approved, 'approved_at' => now()]);
    }
}
