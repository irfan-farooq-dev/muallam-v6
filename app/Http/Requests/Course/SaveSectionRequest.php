<?php

namespace App\Http\Requests\Course;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Adding or renaming a syllabus section (a week, module or chapter).
 */
class SaveSectionRequest extends FormRequest
{
    protected $errorBag = 'section';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => Str::squish((string) $this->input('title')),
            'description' => trim((string) $this->input('description')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['title.required' => 'Give the section a title, e.g. "Week 1: Getting started".'];
    }
}
