<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creating or editing a course in the instructor studio. Drafts can be saved half-finished;
 * CourseReadiness decides what a course needs before it can be sent for review.
 */
class SaveCourseRequest extends FormRequest
{
    public const TITLE_MIN = 10;

    public const TITLE_MAX = 200;

    public const SUMMARY_MAX = 500;

    public const DESCRIPTION_MAX = 20000;

    public const THUMBNAIL_MAX_KILOBYTES = 4096;

    public const FEE_MAX = 10_000_000;

    public const PAYMENT_INSTRUCTIONS_MAX = 2000;

    public const STUDENTS_MAX = 10_000;

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course ? (bool) $this->user()?->can('update', $course) : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $isFree = $this->boolean('is_free');

        $this->merge([
            'title' => Str::squish((string) $this->input('title')),
            'code' => Str::upper(Str::squish((string) $this->input('code'))) ?: null,
            'course_category_id' => $this->input('course_category_id') ?: null,
            'summary' => Str::squish((string) $this->input('summary')) ?: null,
            'description' => trim((string) $this->input('description')) ?: null,
            'is_free' => $isFree,
            'fee_amount' => $isFree ? 0 : $this->input('fee_amount'),
            'currency' => Str::upper((string) $this->input('currency')) ?: 'PKR',
            // Only paid courses keep payment instructions.
            'payment_instructions' => $isFree ? null : (trim((string) $this->input('payment_instructions')) ?: null),
            'max_students' => $this->input('max_students') ?: null,
            'start_date' => $this->input('start_date') ?: null,
            'remove_thumbnail' => $this->boolean('remove_thumbnail'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $course = $this->route('course');

        return [
            'title' => ['required', 'string', 'min:'.self::TITLE_MIN, 'max:'.self::TITLE_MAX],
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9 ._-]*$/'],
            // An inactive category is only allowed if the course already uses it (an admin hid it later).
            'course_category_id' => ['nullable', 'integer', Rule::exists('course_categories', 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhere('id', $course instanceof Course ? $course->course_category_id : 0),
            )],
            'summary' => ['nullable', 'string', 'max:'.self::SUMMARY_MAX],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'thumbnail' => [
                'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::THUMBNAIL_MAX_KILOBYTES,
                'dimensions:min_width=400,min_height=225,max_width=8000,max_height=8000',
            ],
            'remove_thumbnail' => ['boolean'],
            'is_free' => ['boolean'],
            'fee_amount' => [Rule::requiredIf(! $this->boolean('is_free')), 'nullable', 'numeric', 'min:0', 'max:'.self::FEE_MAX],
            'currency' => ['required', Rule::in(config('muallam.course_currencies'))],
            'payment_instructions' => ['nullable', 'string', 'max:'.self::PAYMENT_INSTRUCTIONS_MAX],
            'min_students' => ['required', 'integer', 'min:1', 'max:'.self::STUDENTS_MAX],
            'max_students' => ['nullable', 'integer', 'gte:min_students', 'max:'.self::STUDENTS_MAX],
            'start_date' => ['nullable', 'date_format:Y-m-d', $this->startDateRule($course)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.min' => 'The title must be at least '.self::TITLE_MIN.' characters long.',
            'code.regex' => 'Use letters, numbers, spaces, dots, dashes or underscores, e.g. CS-101.',
            'course_category_id.exists' => 'Choose one of the listed categories.',
            'fee_amount.required' => 'Enter the fee, or make the course free.',
            'currency.in' => 'Choose one of the listed currencies.',
            'max_students.gte' => 'The maximum must be at least the minimum number of students.',
            'start_date.after_or_equal' => 'The start date cannot be in the past.',
            'thumbnail.dimensions' => 'The cover image must be at least 400 by 225 pixels.',
            'thumbnail.max' => 'The cover image must be 4 MB or smaller.',
        ];
    }

    /**
     * A paid course needs a fee above zero.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('is_free') && is_numeric($this->input('fee_amount')) && (float) $this->input('fee_amount') <= 0) {
                    $validator->errors()->add('fee_amount', 'A paid course needs a fee above zero. Turn on "Free" for a free course.');
                }
            },
        ];
    }

    /**
     * New dates must be today or later; an unchanged date on an existing course may already be in the past.
     */
    private function startDateRule(mixed $course): string
    {
        $unchanged = $course instanceof Course && $course->start_date?->toDateString() === $this->input('start_date');

        return $unchanged ? 'nullable' : 'after_or_equal:today';
    }

    public function category(): ?CourseCategory
    {
        return CourseCategory::find($this->validated('course_category_id'));
    }
}
