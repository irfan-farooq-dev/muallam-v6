<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\AssessmentKind;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Results tab: a part of the marks scheme. Activity categories name an activity type; online quizzes need
 * nothing more; exams give their weight, the marks they are entered out of and, when known, their date. The parts
 * may add up to at most 100.
 */
class SaveAssessmentRequest extends FormRequest
{
    protected $errorBag = 'assessment';

    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course && (bool) $this->user()?->can('update', $course);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish((string) $this->input('name')),
            'activity_type' => Str::squish((string) $this->input('activity_type')) ?: null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $assessment = $this->route('assessment');
        $kind = $this->kind();

        return [
            'kind' => [Rule::requiredIf(! $assessment instanceof CourseAssessment), Rule::enum(AssessmentKind::class)],
            'name' => ['required', 'string', 'max:'.CourseAssessment::NAME_MAX],
            // Sessional parts share the sessional total by percentages instead (InstructorResultsController::shareSessional).
            'weight' => [Rule::requiredIf($kind === AssessmentKind::Exam), 'nullable', 'numeric', 'gt:0', 'max:100'],
            'activity_type' => [Rule::requiredIf($kind === AssessmentKind::Activities), 'nullable', 'string', 'max:255'],
            'weigh_by_marks' => ['boolean'],
            'count_best' => ['nullable', 'integer', 'min:1', 'max:50'],
            'out_of' => [Rule::requiredIf($kind === AssessmentKind::Exam), 'nullable', 'numeric', 'gt:0', 'max:1000'],
            'held_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->kind() !== AssessmentKind::Exam) {
                    return;
                }

                /** @var Course $course */
                $course = $this->route('course');
                $assessment = $this->route('assessment');
                $others = (float) $course->assessments()
                    ->when($assessment instanceof CourseAssessment, fn ($query) => $query->whereKeyNot($assessment->getKey()))
                    ->sum('weight');

                if (! $validator->errors()->has('weight') && $others + (float) $this->input('weight') > 100.001) {
                    $validator->errors()->add('weight', 'The parts can add up to at most 100; the others already have '.CourseAssessment::number($others).'.');
                }
            },
            // An activity counted by two parts would count twice.
            function (Validator $validator): void {
                /** @var Course $course */
                $course = $this->route('course');
                $assessment = $this->route('assessment');

                if ($this->kind() !== AssessmentKind::Activities || $validator->errors()->has('activity_type')) {
                    return;
                }

                $types = (new CourseAssessment(['activity_type' => $this->input('activity_type')]))->activityTypes();
                $other = $course->assessments()->where('kind', AssessmentKind::Activities)->get()
                    ->first(fn (CourseAssessment $part): bool => ! ($assessment instanceof CourseAssessment && $part->is($assessment)) && array_intersect($part->activityTypes(), $types) !== []);

                if ($other !== null) {
                    $validator->errors()->add('activity_type', "“{$other->name}” already counts one of these types; change or remove it first.");
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activity_type.required' => 'Choose the type of activity this category counts, e.g. Assignment.',
            'out_of.required' => 'Enter the marks the exam is out of.',
        ];
    }

    /**
     * The part's kind: fixed once saved, chosen when adding.
     */
    private function kind(): ?AssessmentKind
    {
        $assessment = $this->route('assessment');

        return $assessment instanceof CourseAssessment ? $assessment->kind : AssessmentKind::tryFrom((string) $this->input('kind'));
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        $kind = $this->kind();
        $isExam = $kind === AssessmentKind::Exam;

        return [
            'name' => $this->validated('name'),
            ...($isExam ? ['weight' => $this->validated('weight')] : []),
            'activity_type' => $kind === AssessmentKind::Activities ? $this->validated('activity_type') : null,
            'weigh_by_marks' => ! $isExam && $this->boolean('weigh_by_marks'),
            'count_best' => $isExam ? null : ($this->validated('count_best') ?: null),
            'out_of' => $isExam ? $this->validated('out_of') : null,
            'held_on' => $isExam ? $this->validated('held_on') : null,
        ];
    }
}
