<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseLecture;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Schedule tab: adding a make-up class, or moving or editing a class (date, time, room, its lesson, a note).
 */
class SaveClassSessionRequest extends FormRequest
{
    protected $errorBag = 'session';

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && (bool) $this->user()?->can('update', $course);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'course_lecture_id' => $this->input('course_lecture_id') ?: null,
            'room' => Str::squish((string) $this->input('room')) ?: null,
            'note' => Str::squish((string) $this->input('note')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Course $course */
        $course = $this->route('course');

        return [
            'held_on' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:100'],
            // Only this course's lessons.
            'course_lecture_id' => ['nullable', 'integer', Rule::in(CourseLecture::query()
                ->whereIn('course_section_id', $course->sections()->select('id'))
                ->pluck('id')
                ->all())],
            'note' => ['nullable', 'string', 'max:'.CourseClassSession::NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_at.after' => 'The class must end after it starts.',
            'course_lecture_id.in' => 'Choose one of this course\'s lessons.',
        ];
    }
}
