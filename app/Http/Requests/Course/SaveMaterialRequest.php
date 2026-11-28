<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\MaterialKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adding a material to a lecture: an uploaded file (kept private) or a link.
 */
class SaveMaterialRequest extends FormRequest
{
    protected $errorBag = 'material';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'kind' => $this->input('kind') === MaterialKind::Link->value ? MaterialKind::Link->value : MaterialKind::File->value,
            'title' => Str::squish((string) $this->input('title')) ?: null,
            'url' => trim((string) $this->input('url')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isFile = $this->input('kind') === MaterialKind::File->value;

        return [
            'kind' => ['required', Rule::enum(MaterialKind::class)],
            // A file's title defaults to its name; a link needs one.
            'title' => [Rule::requiredIf(! $isFile), 'nullable', 'string', 'max:255'],
            'file' => [Rule::requiredIf($isFile), 'nullable', 'file',
                'mimes:'.implode(',', config('muallam.course_material_types')),
                'max:'.config('muallam.course_material_max_kilobytes')],
            'url' => [Rule::requiredIf(! $isFile), 'nullable', 'string', 'max:500', 'url:https,http'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $megabytes = (int) round(config('muallam.course_material_max_kilobytes') / 1024);

        return [
            'title.required' => 'Give the link a title, e.g. "Slides on Google Drive".',
            'file.required' => 'Choose a file to upload.',
            'file.mimes' => 'Upload a PDF, Word, PowerPoint, Excel, CSV, text, ZIP or image file.',
            'file.max' => "The file must be {$megabytes} MB or smaller.",
            'file.uploaded' => 'The file could not be uploaded. It may be bigger than the server allows.',
            'url.required' => 'Enter the link.',
            'url.url' => 'Enter the full link, starting with https://',
        ];
    }
}
