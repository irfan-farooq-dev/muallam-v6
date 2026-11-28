<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseLecture>
 */
class CourseLectureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_section_id' => CourseSection::factory(),
            'post_id' => null,
            'title' => rtrim(fake()->sentence(4), '.'),
            'summary' => fake()->sentence(10),
            'meeting_url' => null,
            'scheduled_at' => null,
            'is_free_preview' => false,
            'sort_order' => 0,
        ];
    }
}
