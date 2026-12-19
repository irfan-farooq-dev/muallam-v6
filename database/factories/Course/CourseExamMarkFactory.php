<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseAssessment;
use App\Models\Course\CourseExamMark;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseExamMark>
 */
class CourseExamMarkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_assessment_id' => CourseAssessment::factory()->exam(),
            'course_roster_entry_id' => CourseRosterEntry::factory(),
            'obtained' => fake()->numberBetween(10, 50),
        ];
    }
}
