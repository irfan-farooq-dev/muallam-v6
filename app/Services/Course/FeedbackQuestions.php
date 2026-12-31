<?php

namespace App\Services\Course;

use Illuminate\Validation\Rule;

/**
 * The questions of the course feedback form. Answers are stored under these keys, so a question's wording can change
 * but its key must stay.
 */
class FeedbackQuestions
{
    public const TEXT_MAX = 2000;

    /**
     * Statements rated from 1 (strongly disagree) to 5 (strongly agree), by part of the form.
     */
    public const RATINGS = [
        'The course' => [
            'content_clear' => 'The topics were clear and in a sensible order.',
            'content_useful' => 'What I learned is useful for my studies or career.',
            'materials' => 'The slides, notes and other materials helped me learn.',
        ],
        'The instructor' => [
            'explains' => 'The instructor explained the topics clearly.',
            'prepared' => 'The instructor was well prepared and used the class time well.',
            'approachable' => 'I could ask questions and got helpful answers.',
            'respectful' => 'The instructor treated all students fairly and with respect.',
        ],
        'Practical work and marks' => [
            'practice' => 'The labs, assignments and activities helped me understand the topics.',
            'assessments' => 'The quizzes and exams matched what was taught.',
            'marking' => 'The marking was fair, and I got my marks in good time.',
        ],
    ];

    /**
     * @var array<string, array{label: string, options: array<string, string>}>
     */
    public const CHOICES = [
        'pace' => ['label' => 'How was the speed of the course?', 'options' => ['slow' => 'Too slow', 'right' => 'About right', 'fast' => 'Too fast']],
        'workload' => ['label' => 'How much work was it?', 'options' => ['light' => 'Too little', 'right' => 'About right', 'heavy' => 'Too much']],
    ];

    public const TEXTS = [
        'liked' => 'What did you like most about the course?',
        'improve' => 'What should be improved in the course?',
        'teaching' => 'Any suggestions for the instructor or the way of teaching?',
        'topics' => 'Which topics were difficult, or should be added or removed?',
        'other' => 'Anything else you want to say?',
    ];

    /**
     * Only the overall rating is required; any other question can be skipped.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $rules = ['answers' => ['required', 'array'], 'answers.overall' => ['required', 'integer', 'between:1,5']];

        foreach (self::ratings() as $key => $statement) {
            $rules["answers.{$key}"] = ['nullable', 'integer', 'between:1,5'];
        }

        foreach (self::CHOICES as $key => $question) {
            $rules["answers.{$key}"] = ['nullable', 'string', Rule::in(array_keys($question['options']))];
        }

        foreach (array_keys(self::TEXTS) as $key) {
            $rules["answers.{$key}"] = ['nullable', 'string', 'max:'.self::TEXT_MAX];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'answers.required' => 'Choose from 1 to 5 stars.',
            'answers.overall.*' => 'Choose from 1 to 5 stars.',
            'answers.*.max' => 'Please keep it under '.number_format(self::TEXT_MAX).' characters.',
            'answers.*' => 'Choose one of the answers.',
        ];
    }

    /**
     * Validated answers without the skipped ones.
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, int|string>
     */
    public static function clean(array $answers): array
    {
        $clean = [];

        foreach (['overall', ...array_keys(self::ratings())] as $key) {
            if (($answers[$key] ?? null) !== null) {
                $clean[$key] = (int) $answers[$key];
            }
        }

        foreach ([...array_keys(self::CHOICES), ...array_keys(self::TEXTS)] as $key) {
            $text = trim((string) ($answers[$key] ?? ''));

            if ($text !== '') {
                $clean[$key] = $text;
            }
        }

        return $clean;
    }

    /**
     * @return array<string, string>
     */
    public static function ratings(): array
    {
        return array_merge(...array_values(self::RATINGS));
    }
}
