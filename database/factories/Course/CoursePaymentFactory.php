<?php

namespace Database\Factories\Course;

use App\Enums\Course\PaymentStatus;
use App\Models\Course\Course;
use App\Models\Course\CoursePayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CoursePayment>
 */
class CoursePaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->paid(),
            'user_id' => User::factory(),
            'course_title' => 'A paid course',
            'provider' => 'stripe',
            'provider_session_id' => 'cs_test_'.Str::random(24),
            'status' => PaymentStatus::Pending,
            'currency' => 'PKR',
            'list_amount' => 5000,
            'discount_amount' => 0,
            'amount' => 5000,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => ['status' => PaymentStatus::Paid, 'paid_at' => now(), 'instructor_amount' => 5000]);
    }
}
