<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\PromoDiscountType;
use App\Http\Requests\Posts\SavePostRequest;
use App\Models\Course\Course;
use App\Models\Course\CoursePromoCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * A new promo code for a paid course: the code, a percentage or an amount off, and optional limits (number of uses,
 * start and end, typed in the instructor's own time zone). A public code is a sale every visitor gets.
 */
class SavePromoCodeRequest extends FormRequest
{
    protected $errorBag = 'promo';

    public function authorize(): bool
    {
        /** @var Course $course */
        $course = $this->route('course');

        return (bool) $this->user()?->can('update', $course) && ! $course->is_free;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => CoursePromoCode::normalize($this->input('code')),
            'max_uses' => $this->input('max_uses') ?: null,
            'starts_at' => $this->input('starts_at') ?: null,
            'expires_at' => $this->input('expires_at') ?: null,
            'is_public' => $this->boolean('is_public'),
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
            'code' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('course_promo_codes', 'code')->where('course_id', $course->getKey())],
            'discount_type' => ['required', Rule::enum(PromoDiscountType::class)],
            'discount_value' => [
                'required', 'numeric', 'min:0.01',
                $this->input('discount_type') === PromoDiscountType::Percent->value ? 'max:100' : 'max:'.(float) $course->fee_amount,
            ],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
            'timezone' => ['nullable', 'string'],
            'is_public' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Use only letters, numbers, - and _ (no spaces).',
            'code.unique' => 'This course already has that code.',
            'discount_value.max' => $this->input('discount_type') === PromoDiscountType::Percent->value
                ? 'A percentage can be at most 100.'
                : 'The discount can\'t be more than the course fee.',
            'expires_at.after' => 'The end must be after the start.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function promoAttributes(): array
    {
        return [
            ...$this->safe()->only(['code', 'discount_type', 'discount_value', 'max_uses', 'is_public']),
            'starts_at' => $this->localTime('starts_at'),
            'expires_at' => $this->localTime('expires_at'),
        ];
    }

    private function localTime(string $key): ?Carbon
    {
        $value = $this->input($key);

        return is_string($value) && $value !== ''
            ? Carbon::parse($value, SavePostRequest::validTimezone($this->input('timezone')))->setTimezone(config('app.timezone'))
            : null;
    }
}
