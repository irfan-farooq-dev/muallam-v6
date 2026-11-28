<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseSection>
 */
class CourseSectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'title' => 'Week '.fake()->numberBetween(1, 12).': '.rtrim(fake()->sentence(3), '.'),
            'description' => null,
            'sort_order' => 0,
        ];
    }
}
