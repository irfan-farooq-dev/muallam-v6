<?php

namespace App\Http\Requests\Course;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A student handing in (or re-handing in) work: text, a file, or both.
 */
class SubmitActivityRequest extends FormRequest
{
    public const TEXT_MAX = 20000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('submitActivity', [$this->route('course'), $this->route('activity')]);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['submission_text' => trim((string) $this->input('submission_text')) ?: null]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'submission_text' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', config('muallam.course_material_types')), 'max:'.config('muallam.course_material_max_kilobytes')],
            'remove_file' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Upload a PDF, Word, PowerPoint, Excel, CSV, text, ZIP or image file.',
            'file.uploaded' => 'The file could not be uploaded. It may be bigger than the server allows.',
        ];
    }

    /**
     * Something must be handed in: text, a new file, or the file already uploaded earlier.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $activity = $this->route('activity');
                $hasEarlierFile = (bool) $activity->submissions()->whereBelongsTo($this->user())->value('file_path') && ! $this->boolean('remove_file');

                if ($this->input('submission_text') === null && ! $this->hasFile('file') && ! $hasEarlierFile) {
                    $validator->errors()->add('submission_text', 'Write your answer or attach a file.');
                }
            },
        ];
    }
}
