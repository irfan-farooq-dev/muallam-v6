<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Joining a course. Invite-only courses need their join code. For a paid course the student may add how they paid (reference and/or receipt) for the
 * instructor to check; online payments come later.
 */
class EnrollRequest extends FormRequest
{
    public const PROOF_MAX_KILOBYTES = 4096;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('enroll', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['payment_reference' => Str::squish((string) $this->input('payment_reference')) ?: null]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $course = $this->route('course');

        return [
            // Invite-only courses: the code the instructor gave their students (the join link fills it in).
            'join_code' => [
                Rule::requiredIf($course instanceof Course && $course->isInviteOnly()), 'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, Closure $fail) use ($course): void {
                    if ($course instanceof Course && ! $course->joinCodeMatches(is_string($value) ? $value : null)) {
                        $fail('That join code is not right. Ask the instructor for it.');
                    }
                },
            ],
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'promo_code' => ['nullable', 'string', 'max:30'],
            'payment_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::PROOF_MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'join_code.required' => 'Enter the join code from your instructor.',
            'payment_proof.mimes' => 'Upload the receipt as a JPG, PNG, WebP image or a PDF.',
            'payment_proof.max' => 'The receipt must be 4 MB or smaller.',
        ];
    }

    /**
     * University classes may only take students with a university email, or only students on the class list.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $course = $this->route('course');
                $reason = $course instanceof Course ? $course->joinBlockedReason($this->user()) : null;

                if ($reason !== null) {
                    $validator->errors()->add('join', $reason);
                }
            },
        ];
    }
}
