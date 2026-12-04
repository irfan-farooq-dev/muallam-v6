<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizAttempt>
 */
class QuizAttemptFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_quiz_id' => CourseQuiz::factory(),
            'course_enrollment_id' => CourseEnrollment::factory()->approved(),
            'started_at' => now(),
        ];
    }

    public function submitted(int $percent = 80, bool $passed = true): static
    {
        return $this->state(fn (): array => [
            'answers' => [], 'score' => $percent, 'max_score' => 100, 'percent' => $percent, 'passed' => $passed, 'pass_mark' => 60, 'submitted_at' => now(),
        ]);
    }
}
