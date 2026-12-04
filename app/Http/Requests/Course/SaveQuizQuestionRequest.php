<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\QuestionType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A quiz question with 2–10 answer options: exactly one correct for "one right answer", at least one for "several".
 * Empty option rows are ignored. Options keep their ids when edited, so past answers still point at them.
 */
class SaveQuizQuestionRequest extends FormRequest
{
    public const MAX_OPTIONS = 10;

    protected $errorBag = 'question';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $options = collect((array) $this->input('options', []))
            ->filter(fn ($option): bool => is_array($option) && trim((string) ($option['text'] ?? '')) !== '')
            ->map(fn (array $option): array => [
                'id' => isset($option['id']) && $option['id'] !== '' ? (int) $option['id'] : null,
                'text' => trim((string) $option['text']),
                'is_correct' => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])
            ->values()
            ->all();

        $this->merge([
            'prompt' => trim((string) $this->input('prompt')),
            'explanation' => trim((string) $this->input('explanation')) ?: null,
            'points' => $this->input('points') ?: 1,
            'options' => $options,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'form' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::enum(QuestionType::class)],
            'prompt' => ['required', 'string', 'max:2000'],
            'explanation' => ['nullable', 'string', 'max:2000'],
            'points' => ['required', 'integer', 'min:1', 'max:100'],
            'options' => ['array', 'min:2', 'max:'.self::MAX_OPTIONS],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.text' => ['required', 'string', 'max:500'],
            'options.*.is_correct' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $correct = collect($this->input('options'))->where('is_correct', true)->count();

            if ($this->input('type') === QuestionType::Single->value && $correct !== 1) {
                $validator->errors()->add('options', 'Mark exactly one option as the right answer.');
            } elseif ($correct === 0) {
                $validator->errors()->add('options', 'Mark at least one option as right.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prompt.required' => 'Write the question.',
            'options.min' => 'Give at least two answer options.',
            'options.max' => 'Give at most '.self::MAX_OPTIONS.' answer options.',
        ];
    }
}
