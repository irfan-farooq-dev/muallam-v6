<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Roster tab: adding a student by hand (optionally one who already joined: `user_id`), or editing a row.
 */
class SaveRosterEntryRequest extends FormRequest
{
    protected $errorBag = 'entry';

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && (bool) $this->user()?->can('update', $course);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'roll_number' => CourseRosterEntry::normalizeRollNumber((string) $this->input('roll_number')),
            'name' => Str::squish((string) $this->input('name')),
            'email' => CourseRosterEntry::normalizeEmail($this->input('email')),
            'user_id' => $this->input('user_id') ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Course $course */
        $course = $this->route('course');
        $entry = $this->route('rosterEntry');
        $sameCourse = fn ($query) => $query->where('course_id', $course->getKey());

        return [
            'roll_number' => ['required', 'string', 'max:'.CourseRosterEntry::ROLL_NUMBER_MAX,
                Rule::unique('course_roster_entries')->where($sameCourse)->ignore($entry)],
            'name' => ['required', 'string', 'max:'.CourseRosterEntry::NAME_MAX],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('course_roster_entries')->where($sameCourse)->ignore($entry)],
            // A member who joined the course and isn't on the roster yet.
            'user_id' => ['nullable', 'integer', Rule::in($course->enrollments()
                ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
                ->whereNotIn('user_id', $course->rosterEntries()->whereNotNull('user_id')->select('user_id'))
                ->pluck('user_id')
                ->all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'roll_number.unique' => 'This roll number is already on the roster.',
            'email.unique' => 'This email is already on the roster.',
        ];
    }
}
