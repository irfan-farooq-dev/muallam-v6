<?php

namespace App\Http\Requests\Course;

use App\Models\Course\Course;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The instructor of an approved course proposes new main details (Course::LOCKED_DETAILS) and says why.
 * The values are checked like the course form's.
 */
class SaveCourseChangeRequest extends FormRequest
{
    public const REASON_MIN = 10;

    public const REASON_MAX = 2000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('requestChanges', $this->route('course'));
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
            'remove_thumbnail' => $this->boolean('remove_thumbnail'),
            'reason' => trim((string) $this->input('reason')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $course = $this->route('course');

        return [
            ...SaveCourseRequest::detailRules($course instanceof Course ? $course : null, $this->boolean('is_free')),
            'remove_thumbnail' => ['boolean'],
            'reason' => ['required', 'string', 'min:'.self::REASON_MIN, 'max:'.self::REASON_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...(new SaveCourseRequest)->messages(),
            'reason.required' => 'Tell the admins why these details need to change.',
            'reason.min' => 'Please explain a little more (at least '.self::REASON_MIN.' characters).',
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
                    $validator->errors()->add('fee_amount', 'A paid course needs a fee above zero.');
                }
            },
        ];
    }

    /**
     * The proposed values of the locked details (the cover image comes separately).
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->safe()->only(['delivery_mode', 'title', 'code', 'course_category_id', 'summary', 'description', 'is_free', 'fee_amount', 'currency']);
    }
}
