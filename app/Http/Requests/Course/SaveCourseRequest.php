<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\CourseDeliveryMode;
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

    public const JOIN_CODE_MIN = 4;

    public const JOIN_CODE_MAX = 12;

    public const DEGREE_PROGRAM_MAX = 150;

    public const BATCH_MAX = 50;

    public const CLASS_SECTION_MAX = 100;

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course ? (bool) $this->user()?->can('update', $course) : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->keepLockedDetails();

        $isFree = $this->boolean('is_free');
        // Self-paced courses have no dates, no class to fill and nothing to join late.
        $isSelfPaced = $this->input('delivery_mode') === CourseDeliveryMode::SelfPaced->value;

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
            'delivery_mode' => $this->input('delivery_mode') ?: CourseDeliveryMode::InstructorLed->value,
            'min_students' => $isSelfPaced ? 1 : $this->input('min_students'),
            'max_students' => $isSelfPaced ? null : ($this->input('max_students') ?: null),
            'start_date' => $isSelfPaced ? null : ($this->input('start_date') ?: null),
            'end_date' => $isSelfPaced ? null : ($this->input('end_date') ?: null),
            'allows_late_joining' => ! $isSelfPaced && $this->boolean('allows_late_joining'),
            'is_invite_only' => $this->boolean('is_invite_only'),
            // Letters and digits only, upper case; an empty code on an invite-only course is generated when saving.
            'join_code' => $this->boolean('is_invite_only')
                ? (Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $this->input('join_code'))) ?: null)
                : null,
            'remove_thumbnail' => $this->boolean('remove_thumbnail'),
            'pass_mark' => $this->input('pass_mark') ?: 60,
            'gives_certificates' => $this->boolean('gives_certificates'),
            'degree_program' => Str::squish((string) $this->input('degree_program')) ?: null,
            'batch' => Str::squish((string) $this->input('batch')) ?: null,
            'semester_number' => $this->input('semester_number') ?: null,
            'class_section' => Str::squish((string) $this->input('class_section')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $course = $this->route('course');

        return [
            ...self::detailRules($course instanceof Course ? $course : null, $this->boolean('is_free')),
            'remove_thumbnail' => ['boolean'],
            'payment_instructions' => ['nullable', 'string', 'max:'.self::PAYMENT_INSTRUCTIONS_MAX],
            'min_students' => ['required', 'integer', 'min:1', 'max:'.self::STUDENTS_MAX],
            'max_students' => ['nullable', 'integer', 'gte:min_students', 'max:'.self::STUDENTS_MAX],
            'start_date' => ['nullable', 'date_format:Y-m-d', $this->startDateRule($course)],
            'end_date' => ['nullable', 'date_format:Y-m-d', $this->input('start_date') ? 'after_or_equal:start_date' : 'after_or_equal:today'],
            'allows_late_joining' => ['boolean'],
            'pass_mark' => ['required', 'integer', 'min:1', 'max:100'],
            'gives_certificates' => ['boolean'],
            'is_invite_only' => ['boolean'],
            'join_code' => ['nullable', 'string', 'regex:/^[A-Z0-9]{'.self::JOIN_CODE_MIN.','.self::JOIN_CODE_MAX.'}$/'],
            'degree_program' => ['nullable', 'string', 'max:'.self::DEGREE_PROGRAM_MAX],
            'batch' => ['nullable', 'string', 'max:'.self::BATCH_MAX],
            'semester_number' => ['nullable', 'integer', 'min:1', 'max:12'],
            'class_section' => ['nullable', 'string', 'max:'.self::CLASS_SECTION_MAX],
        ];
    }

    /**
     * Rules for the main details (also used when asking to change them on an approved course).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function detailRules(?Course $course, bool $isFree): array
    {
        return [
            'title' => ['required', 'string', 'min:'.self::TITLE_MIN, 'max:'.self::TITLE_MAX],
            'code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9 ._-]*$/'],
            'delivery_mode' => ['required', Rule::enum(CourseDeliveryMode::class)],
            // An inactive category is only allowed if the course already uses it (an admin hid it later).
            'course_category_id' => ['nullable', 'integer', Rule::exists('course_categories', 'id')->where(
                fn ($query) => $query->where('is_active', true)->orWhere('id', $course?->course_category_id ?? 0),
            )],
            'summary' => ['nullable', 'string', 'max:'.self::SUMMARY_MAX],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'thumbnail' => [
                'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::THUMBNAIL_MAX_KILOBYTES,
                'dimensions:min_width=400,min_height=225,max_width=8000,max_height=8000',
            ],
            'is_free' => ['boolean'],
            'fee_amount' => [Rule::requiredIf(! $isFree), 'nullable', 'numeric', 'min:0', 'max:'.self::FEE_MAX],
            'currency' => ['required', Rule::in(config('muallam.course_currencies'))],
        ];
    }

    /**
     * On an approved course the instructor can't change the main details here (they ask an admin instead), so the
     * course's current values are used whatever the form sent. Admins may still change them.
     */
    private function keepLockedDetails(): void
    {
        $course = $this->route('course');

        if (! $course instanceof Course || ! $course->hasLockedDetails() || $this->user()?->can('editLockedDetails', $course)) {
            return;
        }

        $this->files->remove('thumbnail');
        $this->merge([
            'delivery_mode' => $course->delivery_mode->value,
            'title' => $course->title,
            'code' => $course->code,
            'course_category_id' => $course->course_category_id,
            'summary' => $course->summary,
            'description' => $course->description,
            'is_free' => $course->is_free ? '1' : '0',
            'fee_amount' => $course->is_free ? null : $course->fee_amount,
            'currency' => $course->currency ?? 'PKR',
            'remove_thumbnail' => '0',
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pass_mark.min' => 'The pass mark is a percentage from 1 to 100.',
            'pass_mark.max' => 'The pass mark is a percentage from 1 to 100.',
            'semester_number.min' => 'The semester is a number from 1 to 12.',
            'semester_number.max' => 'The semester is a number from 1 to 12.',
            'title.min' => 'The title must be at least '.self::TITLE_MIN.' characters long.',
            'code.regex' => 'Use letters, numbers, spaces, dots, dashes or underscores, e.g. CS-101.',
            'course_category_id.exists' => 'Choose one of the listed categories.',
            'fee_amount.required' => 'Enter the fee, or make the course free.',
            'currency.in' => 'Choose one of the listed currencies.',
            'max_students.gte' => 'The maximum must be at least the minimum number of students.',
            'start_date.after_or_equal' => 'The start date can be at most a year ago.',
            'end_date.after_or_equal' => $this->input('start_date') ? 'The end date cannot be before the start date.' : 'The end date cannot be in the past.',
            'join_code.regex' => 'Use '.self::JOIN_CODE_MIN.' to '.self::JOIN_CODE_MAX.' letters or digits, or leave it empty for a random code.',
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
     * A course already running elsewhere (a university class that began in September) may start in the past,
     * up to a year ago. An unchanged date on an existing course is always kept.
     */
    private function startDateRule(mixed $course): string
    {
        $unchanged = $course instanceof Course && $course->start_date?->toDateString() === $this->input('start_date');

        return $unchanged ? 'nullable' : 'after_or_equal:'.now()->subYear()->toDateString();
    }

    public function category(): ?CourseCategory
    {
        return CourseCategory::find($this->validated('course_category_id'));
    }
}
