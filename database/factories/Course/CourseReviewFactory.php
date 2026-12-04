<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseReview>
 */
class CourseReviewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->enrolling(),
            'user_id' => User::factory(),
            'rating' => fake()->numberBetween(3, 5),
            'body' => fake()->sentence(12),
        ];
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['is_hidden' => true]);
    }
}
