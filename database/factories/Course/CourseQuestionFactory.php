<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseQuestion>
 */
class CourseQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->enrolling(),
            'user_id' => User::factory(),
            'title' => rtrim(fake()->sentence(6), '.').'?',
            'body' => fake()->paragraph(),
            'last_activity_at' => now(),
        ];
    }

    public function answered(): static
    {
        return $this->state(fn (): array => ['answered_at' => now(), 'replies_count' => 1]);
    }
}
