<?php

namespace App\Http\Requests\Course;

use App\Models\Course\CourseCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * An instructor suggesting a course category. It stays hidden until an admin approves it.
 */
class SuggestCourseCategoryRequest extends FormRequest
{
    /**
     * Suggestions a member can have waiting at once.
     */
    public const PENDING_MAX = 3;

    /**
     * Separate error bag, so the suggestion box shows its own errors inside the course form.
     */
    protected $errorBag = 'suggestCategory';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $name = Str::squish((string) $this->input('category_name'));

        $this->merge([
            'category_name' => $name,
            'category_description' => Str::squish((string) $this->input('category_description')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Checked by name and by link name ("data-science"), so "data science" can't be suggested twice.
            'category_name' => ['required', 'string', 'min:3', 'max:100', Rule::unique('course_categories', 'name'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $slug = Str::slug((string) $value);

                    if ($slug === '') {
                        $fail('The name must contain letters or numbers.');
                    } elseif (CourseCategory::where('slug', $slug)->exists()) {
                        $fail('This category already exists or has already been suggested.');
                    }
                }],
            'category_description' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_name.required' => 'Enter the category name.',
            'category_name.unique' => 'This category already exists or has already been suggested.',
        ];
    }
}
