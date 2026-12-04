<?php

namespace Database\Factories\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseUpdate>
 */
class CourseUpdateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'user_id' => fn (array $attributes): ?int => Course::find($attributes['course_id'])?->instructor_id,
            'title' => rtrim(fake()->sentence(4), '.'),
            'body' => fake()->paragraph(),
        ];
    }
}
