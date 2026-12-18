<?php

namespace App\Http\Requests\Course;

use App\Models\Course\AcademicTerm;
use App\Models\Course\Course;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Schedule tab: the academic term a class follows and its weekly class times.
 */
class SaveTimetableRequest extends FormRequest
{
    public const SLOTS_MAX = 14;

    protected $errorBag = 'timetable';

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && (bool) $this->user()?->can('update', $course);
    }

    protected function prepareForValidation(): void
    {
        $slots = collect((array) $this->input('slots', []))
            ->filter(fn ($slot): bool => is_array($slot) && (($slot['weekday'] ?? '') !== '' || ($slot['starts_at'] ?? '') !== ''))
            ->map(fn (array $slot): array => [
                'weekday' => $slot['weekday'] ?? null,
                'starts_at' => $slot['starts_at'] ?? null,
                'ends_at' => $slot['ends_at'] ?? null,
                'room' => Str::squish((string) ($slot['room'] ?? '')) ?: null,
            ])
            ->values()
            ->all();

        $this->merge([
            'academic_term_id' => $this->input('academic_term_id') ?: null,
            'slots' => $slots,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The member's own or a shared term (admins: any), or the one the course already follows.
            'academic_term_id' => ['nullable', 'integer', Rule::in(AcademicTerm::query()
                ->where(fn ($query) => $query->availableTo($this->user())->orWhere('id', $this->route('course')?->academic_term_id))
                ->pluck('id')
                ->all())],
            'slots' => ['array', 'max:'.self::SLOTS_MAX],
            'slots.*.weekday' => ['required', 'integer', 'between:1,7'],
            'slots.*.starts_at' => ['required', 'date_format:H:i'],
            'slots.*.ends_at' => ['required', 'date_format:H:i', 'after:slots.*.starts_at'],
            'slots.*.room' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Without a term, the course's own start and end dates set the range.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Course $course */
                $course = $this->route('course');

                if ($this->input('academic_term_id') === null && $this->input('slots') !== [] && ($course->start_date === null || $course->end_date === null)) {
                    $validator->errors()->add('academic_term_id', 'Choose the academic term, or set the start and end dates on the Details tab first.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'academic_term_id.in' => 'Choose one of your terms or a shared one.',
            'slots.*.weekday.required' => 'Choose the day.',
            'slots.*.starts_at.required' => 'Enter the start time.',
            'slots.*.ends_at.required' => 'Enter the end time.',
            'slots.*.ends_at.after' => 'The class must end after it starts.',
        ];
    }
}
