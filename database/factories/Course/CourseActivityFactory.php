<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseActivity>
 */
class CourseActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'course_section_id' => null,
            'post_id' => null,
            'activity_type' => fake()->randomElement(['Assignment', 'Lab', 'Quiz', 'Viva']),
            'title' => rtrim(fake()->sentence(4), '.'),
            'instructions' => '<p>'.fake()->paragraph().'</p>',
            'total_marks' => 10,
            'requires_submission' => true,
            'due_at' => now()->addWeek(),
            'allow_late' => false,
            'is_published' => true,
            'sort_order' => 0,
        ];
    }
}
