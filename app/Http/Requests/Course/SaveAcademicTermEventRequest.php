<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\AcademicEventKind;
use App\Models\Course\AcademicTermEvent;
use App\Models\Course\AcademicTerm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adding or editing an entry on a term's calendar. Errors go to the "event" bag (the term form is on the same page).
 */
class SaveAcademicTermEventRequest extends FormRequest
{
    protected $errorBag = 'event';

    /**
     * Anyone may enter a new term; changing one needs its owner (or an admin).
     */
    public function authorize(): bool
    {
        $term = $this->route('academicTerm');

        return $term instanceof AcademicTerm ? (bool) $this->user()?->can('update', $term) : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => Str::squish((string) $this->input('title')),
            // One-day events: the end date may be left empty.
            'ends_on' => $this->input('ends_on') ?: $this->input('starts_on'),
            'blocks_classes' => $this->boolean('blocks_classes'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(AcademicEventKind::class)],
            'title' => ['required', 'string', 'max:'.AcademicTermEvent::TITLE_MAX],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'blocks_classes' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ends_on.after_or_equal' => 'The last day cannot be before the first day.'];
    }
}
