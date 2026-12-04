<?php

namespace App\Http\Requests\Course;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A "What's new" note: a short title and the text. Posting one can also notify the enrolled students.
 */
class SaveCourseUpdateRequest extends FormRequest
{
    public const TITLE_MAX = 150;

    public const BODY_MAX = 5000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'body' => trim((string) $this->input('body')),
            'notify_students' => $this->boolean('notify_students'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.self::TITLE_MAX],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'notify_students' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Give the update a short title, e.g. "Two new lessons on joins".',
            'body.required' => 'Write what changed or what students should know.',
        ];
    }
}
