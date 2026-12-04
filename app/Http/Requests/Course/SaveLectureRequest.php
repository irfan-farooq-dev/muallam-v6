<?php

namespace App\Http\Requests\Course;

use App\Enums\PostStatus;
use App\Http\Requests\Posts\SavePostRequest;
use App\Models\Course\Course;
use App\Support\YouTube;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adding or editing a lecture: title, summary, an optional linked post (the course instructor's own, not a draft),
 * a YouTube lesson video and its length, a meeting link and time (typed in the instructor's own time zone; not used by
 * self-paced courses), and whether it is a free preview.
 */
class SaveLectureRequest extends FormRequest
{
    protected $errorBag = 'lecture';

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->route('course'));
    }

    protected function prepareForValidation(): void
    {
        /** @var Course $course */
        $course = $this->route('course');
        $isSelfPaced = $course->isSelfPaced();

        $this->merge([
            'title' => Str::squish((string) $this->input('title')),
            'summary' => trim((string) $this->input('summary')) ?: null,
            'post_id' => $this->input('post_id') ?: null,
            'video_url' => trim((string) $this->input('video_url')) ?: null,
            'duration_minutes' => $this->input('duration_minutes') ?: null,
            'meeting_url' => $isSelfPaced ? null : (trim((string) $this->input('meeting_url')) ?: null),
            'scheduled_at' => $isSelfPaced ? null : ($this->input('scheduled_at') ?: null),
            'is_free_preview' => $this->boolean('is_free_preview'),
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
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'post_id' => ['nullable', 'integer', Rule::exists('posts', 'id')->where(
                fn ($query) => $query->where('user_id', $course->instructor_id)->where('status', '!=', PostStatus::Draft->value),
            )],
            'video_url' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail): void {
                if (YouTube::videoId(is_string($value) ? $value : null) === null) {
                    $fail('Paste a YouTube video link (unlisted videos work).');
                }
            }],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'meeting_url' => ['nullable', 'string', 'max:500', 'url:https,http'],
            'scheduled_at' => ['nullable', 'date', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->scheduledAt() === null) {
                    $fail('Enter a valid date and time.');
                }
            }],
            'timezone' => ['nullable', 'string'],
            'is_free_preview' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Give the lecture a title.',
            'post_id.exists' => 'Choose one of your own posts (drafts can\'t be linked).',
            'meeting_url.url' => 'Enter the full meeting link, starting with https://',
        ];
    }

    /**
     * The class time: typed in the instructor's time zone, returned in UTC for saving.
     */
    public function scheduledAt(): ?Carbon
    {
        $value = $this->input('scheduled_at');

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
    public function lectureAttributes(): array
    {
        return [
            ...$this->safe()->only(['title', 'summary', 'video_url', 'duration_minutes', 'post_id', 'meeting_url', 'is_free_preview']),
            'scheduled_at' => $this->scheduledAt(),
        ];
    }
}
