<?php

namespace Database\Factories\Course;

use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(4), '.');

        return [
            'instructor_id' => User::factory(),
            'course_category_id' => CourseCategory::factory(),
            'code' => strtoupper(fake()->bothify('???-###')),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numberBetween(1000, 999999),
            'summary' => fake()->sentence(12),
            'description' => '<p>'.fake()->paragraph().'</p>',
            'is_free' => true,
            'fee_amount' => 0,
            'currency' => 'PKR',
            'min_students' => 1,
            'max_students' => null,
            'start_date' => now()->addWeeks(2)->toDateString(),
            'status' => CourseStatus::Draft,
        ];
    }

    /**
     * Approved by an admin and accepting enrolments.
     */
    public function enrolling(): static
    {
        return $this->state(fn (): array => ['status' => CourseStatus::Enrolling, 'approved_at' => now()]);
    }

    /**
     * Learn-at-your-own-pace: no dates or student limits.
     */
    public function selfPaced(): static
    {
        return $this->state(fn (): array => [
            'delivery_mode' => CourseDeliveryMode::SelfPaced,
            'min_students' => 1,
            'max_students' => null,
            'start_date' => null,
            'end_date' => null,
            'allows_late_joining' => false,
        ]);
    }

    public function paid(float $amount = 5000, string $currency = 'PKR'): static
    {
        return $this->state(fn (): array => ['is_free' => false, 'fee_amount' => $amount, 'currency' => $currency]);
    }
}
