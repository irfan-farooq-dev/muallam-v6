<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseQuiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseQuiz>
 */
class CourseQuizFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->enrolling(),
            'course_section_id' => null,
            'title' => rtrim(fake()->sentence(3), '.').' quiz',
            'is_required' => true,
            'is_published' => true,
            'sort_order' => 0,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (): array => ['is_published' => false]);
    }
}
