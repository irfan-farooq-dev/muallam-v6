{{--
    Fields of the lecture form (new and edit). Expects $formId, $lecture (may be new), $posts, $errorBag, $course.
    Self-paced courses have no class time or meeting link; any course can add a lesson video.
    Old input is only used for the form that failed ($formId matches old('form')).
--}}
@php
    $isThisForm = old('form') === $formId;
    $value = fn (string $key, mixed $default) => $isThisForm ? old($key, $default) : $default;
    $fieldError = fn (string $key): ?string => $isThisForm ? $errorBag->first($key) : null;
    $isSelfPaced = $course->isSelfPaced();
@endphp
<input type="hidden" name="form" value="{{ $formId }}">
<input type="hidden" name="timezone" x-data x-init="$el.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">
<div class="row g-2">
    <div class="col-12">
        <label class="form-label small fw-semibold" for="{{ $formId }}-title">Lecture title</label>
        <input type="text" id="{{ $formId }}-title" name="title" maxlength="255" required value="{{ $value('title', $lecture->title) }}"
               @class(['form-control form-control-sm', 'is-invalid' => $fieldError('title')]) placeholder="e.g. Tables, rows and keys">
        <div class="field-error">{{ $fieldError('title') }}</div>
    </div>
    <div class="col-12">
        <label class="form-label small fw-semibold" for="{{ $formId }}-summary">Summary <span class="text-secondary fw-normal">(optional)</span></label>
        <textarea id="{{ $formId }}-summary" name="summary" rows="2" maxlength="2000" class="form-control form-control-sm"
                  placeholder="What this lecture covers, or what to prepare.">{{ $value('summary', $lecture->summary) }}</textarea>
    </div>
    <div class="col-md-8">
        <label class="form-label small fw-semibold" for="{{ $formId }}-video">Lesson video <span class="text-secondary fw-normal">(optional)</span></label>
        <input type="url" id="{{ $formId }}-video" name="video_url" maxlength="500" value="{{ $value('video_url', $lecture->video_url) }}"
               @class(['form-control form-control-sm', 'is-invalid' => $fieldError('video_url')]) placeholder="https://youtu.be/...">
        <div class="option-help">A YouTube link. Upload the video as <strong>Unlisted</strong> so only people with the link can find it; it plays inside the classroom.</div>
        <div class="field-error">{{ $fieldError('video_url') }}</div>
    </div>
    <div class="col-md-4">
        <label class="form-label small fw-semibold" for="{{ $formId }}-duration">Length in minutes <span class="text-secondary fw-normal">(optional)</span></label>
        <input type="number" id="{{ $formId }}-duration" name="duration_minutes" min="1" max="1440" value="{{ $value('duration_minutes', $lecture->duration_minutes) }}"
               @class(['form-control form-control-sm', 'is-invalid' => $fieldError('duration_minutes')]) placeholder="e.g. 12">
        <div class="field-error">{{ $fieldError('duration_minutes') }}</div>
    </div>
    <div class="col-md-6">
        <label class="form-label small fw-semibold" for="{{ $formId }}-post">Linked post <span class="text-secondary fw-normal">(optional)</span></label>
        <select id="{{ $formId }}-post" name="post_id" @class(['form-select form-select-sm', 'is-invalid' => $fieldError('post_id')])>
            <option value="">No post</option>
            @foreach ($posts as $post)
                <option value="{{ $post->id }}" @selected((string) $value('post_id', $lecture->post_id) === (string) $post->id)>
                    {{ $post->title }}{{ $post->status !== \App\Enums\PostStatus::Published ? ' ('.$post->status->label().')' : '' }}
                </option>
            @endforeach
        </select>
        <div class="option-help">One of your posts as reading for this lecture. Private and restricted posts become readable by enrolled students.</div>
        <div class="field-error">{{ $fieldError('post_id') }}</div>
    </div>
    @unless ($isSelfPaced)
    <div class="col-md-6">
        <label class="form-label small fw-semibold" for="{{ $formId }}-meeting">Meeting link <span class="text-secondary fw-normal">(optional)</span></label>
        <input type="url" id="{{ $formId }}-meeting" name="meeting_url" maxlength="500" value="{{ $value('meeting_url', $lecture->meeting_url) }}"
               @class(['form-control form-control-sm', 'is-invalid' => $fieldError('meeting_url')]) placeholder="https://meet.google.com/... or Zoom / YouTube link">
        <div class="option-help">Only enrolled students see it.</div>
        <div class="field-error">{{ $fieldError('meeting_url') }}</div>
    </div>
    <div class="col-md-6">
        <label class="form-label small fw-semibold" for="{{ $formId }}-time">Class time <span class="text-secondary fw-normal">(optional, your local time)</span></label>
        <input type="datetime-local" id="{{ $formId }}-time" name="scheduled_at" value="{{ $isThisForm ? old('scheduled_at') : '' }}"
               @if (! $isThisForm && $lecture->scheduled_at) data-utc="{{ $lecture->scheduled_at->toIso8601String() }}" @endif
               @class(['form-control form-control-sm local-datetime', 'is-invalid' => $fieldError('scheduled_at')])>
        <div class="field-error">{{ $fieldError('scheduled_at') }}</div>
    </div>
    @endunless
    <div class="col-md-6 d-flex align-items-end">
        <div class="form-check form-switch mb-1">
            <input class="form-check-input" type="checkbox" role="switch" id="{{ $formId }}-preview" name="is_free_preview" value="1"
                   @checked($value('is_free_preview', $lecture->is_free_preview))>
            <label class="form-check-label small" for="{{ $formId }}-preview">Free preview: anyone can open it from the course page</label>
        </div>
    </div>
</div>
