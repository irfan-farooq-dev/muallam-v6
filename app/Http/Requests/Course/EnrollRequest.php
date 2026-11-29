<?php

namespace App\Http\Requests\Course;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Joining a course. For a paid course the student may add how they paid (reference and/or receipt) for the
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
        return [
            'payment_reference' => ['nullable', 'string', 'max:255'],
            'payment_proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::PROOF_MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_proof.mimes' => 'Upload the receipt as a JPG, PNG, WebP image or a PDF.',
            'payment_proof.max' => 'The receipt must be 4 MB or smaller.',
        ];
    }
}
