<?php

namespace Database\Factories\Course;

use App\Models\Course\QuizOption;
use App\Models\Course\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuizOption>
 */
class QuizOptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_question_id' => QuizQuestion::factory(),
            'text' => fake()->words(3, true),
            'is_correct' => false,
            'sort_order' => 0,
        ];
    }
}
