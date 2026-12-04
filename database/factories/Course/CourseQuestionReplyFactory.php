<?php

namespace Database\Factories\Course;

use App\Models\Course\CourseQuestion;
use App\Models\Course\CourseQuestionReply;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseQuestionReply>
 */
class CourseQuestionReplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_question_id' => CourseQuestion::factory(),
            'user_id' => User::factory(),
            'body' => fake()->paragraph(),
        ];
    }
}
