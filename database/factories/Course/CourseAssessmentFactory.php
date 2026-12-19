<?php

namespace Database\Factories\Course;

use App\Enums\Course\AssessmentKind;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseAssessment>
 */
class CourseAssessmentFactory extends Factory
{
    /**
     * A sessional category of assignments.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'kind' => AssessmentKind::Activities,
            'name' => 'Assignments',
            'weight' => 10,
            'activity_type' => 'Assignment',
        ];
    }

    public function exam(string $name = 'Midterm', float $weight = 35, float $outOf = 50): static
    {
        return $this->state(['kind' => AssessmentKind::Exam, 'name' => $name, 'weight' => $weight, 'activity_type' => null, 'out_of' => $outOf]);
    }
}
