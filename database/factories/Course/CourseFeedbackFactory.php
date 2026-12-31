<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseFeedback;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseFeedback>
 */
class CourseFeedbackFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->enrolling(),
            'respondent_key' => 'email:'.fake()->unique()->safeEmail(),
            'is_from_link' => false,
            'answers' => ['overall' => fake()->numberBetween(3, 5), 'explains' => fake()->numberBetween(3, 5), 'improve' => fake()->sentence()],
        ];
    }
}
