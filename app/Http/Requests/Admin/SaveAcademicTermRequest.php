<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Adding or editing a university semester (Admin > Academic terms).
 */
class SaveAcademicTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'institution' => Str::squish((string) $this->input('institution')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'institution' => ['nullable', 'string', 'max:150'],
            'classes_start_on' => ['required', 'date_format:Y-m-d'],
            'classes_end_on' => ['required', 'date_format:Y-m-d', 'after:classes_start_on', 'before_or_equal:'.$this->yearAfterStart()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'classes_end_on.after' => 'Classes must end after they start.',
            'classes_end_on.before_or_equal' => 'A term can be at most a year long.',
        ];
    }

    private function yearAfterStart(): string
    {
        $start = strtotime((string) $this->input('classes_start_on'));

        return $start ? date('Y-m-d', strtotime('+1 year', $start)) : '2999-12-31';
    }
}
