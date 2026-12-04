<?php

namespace Database\Factories\Course;

use App\Enums\Course\ChangeRequestStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseChangeRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseChangeRequest>
 */
class CourseChangeRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory()->enrolling(),
            'user_id' => fn (array $attributes): ?int => Course::find($attributes['course_id'])?->instructor_id,
            'changes' => ['title' => 'A better course title'],
            'previous' => fn (array $attributes): array => ['title' => Course::find($attributes['course_id'])?->title],
            'reason' => 'The old title did not describe the course well.',
            'status' => ChangeRequestStatus::Pending,
        ];
    }
}
