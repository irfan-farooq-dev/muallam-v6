<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adding or editing a course category (Admin > Course categories).
 */
class SaveCourseCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $name = Str::squish((string) $this->input('name'));

        $this->merge([
            'name' => $name,
            // Empty link: build it from the name.
            'slug' => Str::slug((string) $this->input('slug')) ?: Str::slug($name),
            'description' => Str::squish((string) $this->input('description')) ?: null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->route('courseCategory');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('course_categories', 'name')->ignore($category)],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('course_categories', 'slug')->ignore($category)],
            'description' => ['nullable', 'string', 'max:300'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'A course category with this name already exists.',
            'slug.unique' => 'Another course category already uses this link.',
            'slug.required' => 'The name must contain letters or numbers.',
        ];
    }
}
