<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseQuiz;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A quiz's details: its place (a section, or the course's one final quiz), whether it is required, limits, and
 * whether students can see it (only once it has questions).
 */
class SaveQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => Str::squish((string) $this->input('title')),
            'description' => trim((string) $this->input('description')) ?: null,
            'course_section_id' => $this->input('course_section_id') ?: null,
            'time_limit_minutes' => $this->input('time_limit_minutes') ?: null,
            'max_attempts' => $this->input('max_attempts') ?: null,
            'is_required' => $this->boolean('is_required'),
            'is_published' => $this->boolean('is_published'),
            'shuffle_questions' => $this->boolean('shuffle_questions'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Course $course */
        $course = $this->route('course');
        $quiz = $this->route('quiz');

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            // Empty = the final quiz, of which a course has one.
            'course_section_id' => ['nullable', 'integer', Rule::exists('course_sections', 'id')->where('course_id', $course->getKey())],
            'placement' => [function (string $attribute, mixed $value, Closure $fail) use ($course, $quiz): void {
                $otherFinal = $course->quizzes()->whereNull('course_section_id')
                    ->when($quiz instanceof CourseQuiz, fn ($query) => $query->whereKeyNot($quiz->getKey()))
                    ->exists();

                if ($this->input('course_section_id') === null && $otherFinal) {
                    $fail('The course already has a final quiz. Choose a section for this one.');
                }
            }],
            'is_required' => ['boolean'],
            'is_published' => ['boolean', function (string $attribute, mixed $value, Closure $fail) use ($quiz): void {
                if ($value && (! $quiz instanceof CourseQuiz || ! $quiz->questions()->exists())) {
                    $fail('Add at least one question before publishing the quiz.');
                }
            }],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'max_attempts' => ['nullable', 'integer', 'min:1', 'max:20'],
            'shuffle_questions' => ['boolean'],
        ];
    }

    /**
     * "placement" is not a form field; it is added so its rule (one final quiz per course) always runs.
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [...$this->all(), 'placement' => true];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Give the quiz a title.',
            'course_section_id.exists' => 'Choose one of this course\'s sections.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function quizAttributes(): array
    {
        return $this->safe()->except(['placement']);
    }
}
