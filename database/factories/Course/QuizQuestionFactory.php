<?php

namespace Database\Factories\Course;

use App\Enums\Course\QuestionType;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizOption;
use App\Models\Course\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizQuestion>
 */
class QuizQuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_quiz_id' => CourseQuiz::factory(),
            'type' => QuestionType::Single,
            'prompt' => rtrim(fake()->sentence(6), '.').'?',
            'points' => 1,
            'sort_order' => 0,
        ];
    }

    /**
     * Adds answer options; the ones at the given positions are correct.
     *
     * @param  list<string>  $texts
     * @param  list<int>  $correct
     */
    public function withOptions(array $texts = ['Right', 'Wrong', 'Also wrong'], array $correct = [0]): static
    {
        return $this->afterCreating(function (QuizQuestion $question) use ($texts, $correct): void {
            foreach ($texts as $position => $text) {
                QuizOption::factory()->for($question, 'question')->create([
                    'text' => $text, 'is_correct' => in_array($position, $correct, true), 'sort_order' => $position,
                ]);
            }
        });
    }
}
