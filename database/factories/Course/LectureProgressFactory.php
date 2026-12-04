<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\LectureProgress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LectureProgress>
 */
class LectureProgressFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_enrollment_id' => CourseEnrollment::factory()->approved(),
            'course_lecture_id' => CourseLecture::factory(),
            'completed_at' => now(),
        ];
    }
}
