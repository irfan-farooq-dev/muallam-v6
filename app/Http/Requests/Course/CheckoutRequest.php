<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Paying for a course by card, with an optional promo code. Invite-only courses still need their join code.
 */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('payByCard', $this->route('course'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $course = $this->route('course');

        return [
            'join_code' => [
                Rule::requiredIf($course instanceof Course && $course->isInviteOnly()), 'nullable', 'string', 'max:20',
                function (string $attribute, mixed $value, Closure $fail) use ($course): void {
                    if ($course instanceof Course && ! $course->joinCodeMatches(is_string($value) ? $value : null)) {
                        $fail('That join code is not right. Ask the instructor for it.');
                    }
                },
            ],
            'promo_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['join_code.required' => 'Enter the join code from your instructor.'];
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
