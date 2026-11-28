<?php

namespace Database\Factories\Course;

use App\Enums\Course\SubmissionStatus;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\CourseActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivitySubmission>
 */
class ActivitySubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_activity_id' => CourseActivity::factory(),
            'user_id' => User::factory(),
            'submission_text' => fake()->paragraph(),
            'file_path' => null,
            'status' => SubmissionStatus::Submitted,
            'submitted_at' => now(),
        ];
    }

    public function graded(float $marks = 8): static
    {
        return $this->state(fn (): array => ['status' => SubmissionStatus::Graded, 'obtained_marks' => $marks, 'graded_at' => now()]);
    }
}
