<?php

namespace App\Http\Requests\Course;

use App\Enums\Course\AssessmentKind;
use App\Enums\PostStatus;
use App\Http\Requests\Posts\SavePostRequest;
use App\Models\Course\Course;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Creating or editing an activity: any label (Assignment, Lab, Quiz, Viva...), instructions, marks, an optional
 * section, the class it is held in, linked post (the instructor's own, not a draft) and attachment, a due time in the instructor's time zone, and how
 * students hand in: on the website, through an outside link (e.g. a Google Form), or not online.
 */
class SaveActivityRequest extends FormRequest
{
    public const TYPE_SUGGESTIONS = ['Assignment', 'Lab', 'Quiz', 'Viva', 'Project', 'Presentation'];

    public const MARKS_MAX = 1000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'activity_type' => Str::squish((string) $this->input('activity_type')),
            'title' => Str::squish((string) $this->input('title')),
            'instructions' => trim((string) $this->input('instructions')) ?: null,
            'course_section_id' => $this->input('course_section_id') ?: null,
            'course_class_session_id' => $this->input('course_class_session_id') ?: null,
            'post_id' => $this->input('post_id') ?: null,
            'due_at' => $this->input('due_at') ?: null,
            'hand_in' => $this->input('hand_in', $this->boolean('requires_submission') ? 'online' : 'none'),
            'submission_link' => trim((string) $this->input('submission_link')) ?: null,
            'allow_late' => $this->boolean('allow_late'),
            'is_published' => $this->boolean('is_published'),
            'remove_attachment' => $this->boolean('remove_attachment'),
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
            'activity_type' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'course_section_id' => ['nullable', 'integer', Rule::exists('course_sections', 'id')->where('course_id', $course->getKey())],
            'course_class_session_id' => ['nullable', 'integer', Rule::exists('course_class_sessions', 'id')->where('course_id', $course->getKey())],
            'post_id' => ['nullable', 'integer', Rule::exists('posts', 'id')->where(
                fn ($query) => $query->where('user_id', $course->instructor_id)->where('status', '!=', PostStatus::Draft->value),
            )],
            'attachment' => ['nullable', 'file', 'mimes:'.implode(',', config('muallam.course_material_types')), 'max:'.config('muallam.course_material_max_kilobytes')],
            'remove_attachment' => ['boolean'],
            'total_marks' => ['required', 'numeric', 'min:0.5', 'max:'.self::MARKS_MAX],
            'hand_in' => ['required', Rule::in(['online', 'link', 'none'])],
            'submission_link' => ['nullable', Rule::requiredIf($this->input('hand_in') === 'link'), 'url:http,https', 'max:500'],
            'due_at' => ['nullable', 'date', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->dueAt() === null) {
                    $fail('Enter a valid date and time.');
                }
            }],
            'timezone' => ['nullable', 'string'],
            'allow_late' => ['boolean'],
            'is_published' => ['boolean'],
            // For a type no part of the marks scheme counts yet: the sessional part to count it in, or a new one.
            'count_in' => ['nullable', 'string', Rule::in(['new', ...$course->assessments()->where('kind', AssessmentKind::Activities)->pluck('id')->map(strval(...))])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'activity_type.required' => 'Choose or type the kind of activity, e.g. Assignment.',
            'post_id.exists' => "Choose one of your own posts (drafts can't be linked).",
            'course_section_id.exists' => 'Choose one of this course\'s sections.',
            'course_class_session_id.exists' => 'Choose one of this course\'s classes.',
            'count_in.in' => 'Choose one of the sessional parts.',
            'attachment.mimes' => 'Attach a PDF, Word, PowerPoint, Excel, CSV, text, ZIP or image file.',
            'submission_link.required' => 'Paste the link students use to hand in, e.g. your Google Form.',
            'submission_link.url' => 'Enter a full link starting with https://.',
        ];
    }

    /**
     * The due time: typed in the instructor's time zone, returned in UTC for saving.
     */
    public function dueAt(): ?Carbon
    {
        $value = $this->input('due_at');

        if (! is_string($value) || $value === '') {
            return null;
        }

        return rescue(
            fn (): Carbon => Carbon::parse($value, SavePostRequest::validTimezone($this->input('timezone')))->setTimezone(config('app.timezone')),
            null,
            report: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function activityAttributes(): array
    {
        return [
            ...$this->safe()->only(['activity_type', 'title', 'instructions', 'course_section_id', 'course_class_session_id', 'post_id', 'total_marks', 'allow_late', 'is_published']),
            'requires_submission' => $this->validated('hand_in') === 'online',
            'submission_link' => $this->validated('hand_in') === 'link' ? $this->validated('submission_link') : null,
            'due_at' => $this->dueAt(),
        ];
    }
}
