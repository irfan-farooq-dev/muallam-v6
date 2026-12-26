@extends('layouts.member')

@section('title', $activity->exists ? 'Edit activity' : 'New activity')

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
@endsection

@section('member_content')
    <p class="text-secondary mb-4">For <strong>{{ $course->title }}</strong></p>

    <form method="POST" enctype="multipart/form-data" novalidate
          action="{{ $activity->exists ? route('instructor.courses.activities.update', [$course, $activity]) : route('instructor.courses.activities.store', $course) }}"
          x-data="{ type: @js(old('activity_type', $activity->activity_type)), handIn: @js(old('hand_in', $activity->submission_link ? 'link' : ($activity->requires_submission ? 'online' : 'none'))), removeAttachment: false,
                    parts: @js($schemeParts ?? []), countIn: @js((string) old('count_in', '')),
                    part() { const type = this.type.trim().replace(/\s+/g, ' ').toLowerCase(); return type === '' ? null : this.parts.find((part) => part.types.includes(type)); } }">
        @csrf
        @if ($activity->exists)
            @method('PUT')
        @endif
        <input type="hidden" name="timezone" x-init="$el.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'">

        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="activity_type" class="form-label fw-semibold">Type</label>
                        <input type="text" id="activity_type" name="activity_type" maxlength="50" x-model="type"
                               @class(['form-control', 'is-invalid' => $errors->has('activity_type')])>
                        <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Quick choices">
                            @foreach ($typeSuggestions as $suggestion)
                                <button type="button" class="btn btn-sm activity-type-chip" :class="type === @js($suggestion) ? 'btn-accent' : 'btn-outline-secondary'"
                                        @click="type = @js($suggestion)">{{ $suggestion }}</button>
                            @endforeach
                        </div>
                        <div class="field-error">{{ $errors->first('activity_type') }}</div>
                    </div>
                    <div class="col-md-8">
                        <label for="title" class="form-label fw-semibold">Title</label>
                        <input type="text" id="title" name="title" maxlength="255" value="{{ old('title', $activity->title) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('title')]) placeholder="e.g. Design a library database">
                        <div class="field-error">{{ $errors->first('title') }}</div>
                    </div>

                    @if ($schemeParts !== null)
                        <div class="col-12" data-counts-in>
                            <div class="small" x-show="part()" x-cloak>
                                <i class="bi bi-check2-circle text-success me-1"></i>Counts in the sessional as <strong x-text="part()?.name"></strong> (<span x-text="part()?.share"></span>).
                                <a href="{{ route('instructor.courses.results', $course) }}#sessional-shares">Change the shares</a>
                            </div>
                            <div x-show="!part() && type.trim() !== ''" x-cloak>
                                <label for="count_in" class="form-label fw-semibold">Counts in the sessional as</label>
                                <select id="count_in" name="count_in" x-model="countIn" :disabled="!!part()" @class(['form-select', 'is-invalid' => $errors->has('count_in')])>
                                    <option value="">Not counted in the result</option>
                                    <option value="new">A new part for this type</option>
                                    @foreach ($schemeParts as $schemePart)
                                        <option value="{{ $schemePart['id'] }}">{{ $schemePart['name'] }} ({{ $schemePart['share'] }})</option>
                                    @endforeach
                                </select>
                                <div class="field-error">{{ $errors->first('count_in') }}</div>
                                <div class="option-help">Applies to every activity of this type. A new part starts at 0%; set its percentage on the Results tab.</div>
                            </div>
                        </div>
                    @elseif (! $course->isSelfPaced())
                        <div class="col-12 small text-secondary">To count activities in the final result, set the marks scheme on the <a href="{{ route('instructor.courses.results', $course) }}">Results</a> tab.</div>
                    @endif

                    <div class="col-12">
                        <label for="instructions" class="form-label fw-semibold">Instructions</label>
                        <textarea id="instructions" name="instructions" rows="7" maxlength="20000" class="form-control"
                                  placeholder="What to do, how it is marked, and what to hand in.">{{ old('instructions', $activity->instructions) }}</textarea>
                    </div>

                    <div class="col-md-6">
                        <label for="course_section_id" class="form-label fw-semibold">Section <span class="text-secondary fw-normal">(optional)</span></label>
                        <select id="course_section_id" name="course_section_id" @class(['form-select', 'is-invalid' => $errors->has('course_section_id')])>
                            <option value="">Whole course</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" @selected((string) old('course_section_id', $activity->course_section_id) === (string) $section->id)>{{ $section->title }}</option>
                            @endforeach
                        </select>
                        <div class="field-error">{{ $errors->first('course_section_id') }}</div>
                    </div>
                    <div class="col-md-6">
                        <label for="post_id" class="form-label fw-semibold">Linked post <span class="text-secondary fw-normal">(optional)</span></label>
                        <select id="post_id" name="post_id" @class(['form-select', 'is-invalid' => $errors->has('post_id')])>
                            <option value="">No post</option>
                            @foreach ($posts as $post)
                                <option value="{{ $post->id }}" @selected((string) old('post_id', $activity->post_id) === (string) $post->id)>
                                    {{ $post->title }}{{ $post->status !== \App\Enums\PostStatus::Published ? ' ('.$post->status->label().')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="field-error">{{ $errors->first('post_id') }}</div>
                    </div>

                    @if ($classes->isNotEmpty())
                        <div class="col-12">
                            <label for="course_class_session_id" class="form-label fw-semibold">Held in class on <span class="text-secondary fw-normal">(optional)</span></label>
                            <select id="course_class_session_id" name="course_class_session_id" @class(['form-select', 'is-invalid' => $errors->has('course_class_session_id')])>
                                <option value="">No particular class</option>
                                @foreach ($classes as $class)
                                    <option value="{{ $class->id }}" @selected((string) old('course_class_session_id', $activity->course_class_session_id) === (string) $class->id)>{{ $class->held_on->format('D j M Y') }}, {{ $class->timeLabel() }}</option>
                                @endforeach
                            </select>
                            <div class="field-error">{{ $errors->first('course_class_session_id') }}</div>
                            <div class="option-help">Highlights that date on the attendance sheet and on your students' attendance page. Without a class, the class on its due day is highlighted, except for assignments and projects.</div>
                        </div>
                    @endif

                    <div class="col-12">
                        <span class="form-label fw-semibold d-block">Attachment <span class="text-secondary fw-normal">(optional, e.g. a worksheet or starter files)</span></span>
                        @if ($activity->attachment_path)
                            <div class="small mb-2" x-show="!removeAttachment">
                                <i class="bi bi-paperclip me-1"></i>{{ $activity->attachment_name }}
                                <button type="button" class="btn btn-sm btn-link text-danger" @click="removeAttachment = true">Remove</button>
                            </div>
                        @endif
                        <input type="hidden" name="remove_attachment" :value="removeAttachment ? 1 : 0">
                        <input type="file" name="attachment" @class(['form-control', 'is-invalid' => $errors->has('attachment')])
                               accept="{{ collect(config('muallam.course_material_types'))->map(fn ($type) => '.'.$type)->implode(',') }}">
                        <div class="field-error">{{ $errors->first('attachment') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-4">
                        <label for="total_marks" class="form-label fw-semibold">Total marks</label>
                        <input type="number" id="total_marks" name="total_marks" min="0.5" max="{{ \App\Http\Requests\Course\SaveActivityRequest::MARKS_MAX }}" step="0.5"
                               value="{{ old('total_marks', rtrim(rtrim((string) $activity->total_marks, '0'), '.')) }}" @class(['form-control', 'is-invalid' => $errors->has('total_marks')])>
                        <div class="field-error">{{ $errors->first('total_marks') }}</div>
                    </div>
                    <div class="col-sm-8">
                        <label for="due_at" class="form-label fw-semibold">Due <span class="text-secondary fw-normal">(optional, your local time)</span></label>
                        <input type="datetime-local" id="due_at" name="due_at" value="{{ old('due_at') }}"
                               @if (! old('due_at') && $activity->due_at) data-utc="{{ $activity->due_at->toIso8601String() }}" @endif
                               @class(['form-control local-datetime', 'is-invalid' => $errors->has('due_at')])>
                        <div class="field-error">{{ $errors->first('due_at') }}</div>
                    </div>
                    <div class="col-12">
                        <div class="form-label fw-semibold">How students hand in</div>
                        <div class="d-flex flex-column gap-1" role="radiogroup">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="hand_in" id="hand_in_online" value="online" x-model="handIn">
                                <label class="form-check-label" for="hand_in_online">On the website (text or a file)</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="hand_in" id="hand_in_link" value="link" x-model="handIn">
                                <label class="form-check-label" for="hand_in_link">Through a link, e.g. a Google Form (no files stored here)</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="hand_in" id="hand_in_none" value="none" x-model="handIn">
                                <label class="form-check-label" for="hand_in_none">Not online: in class, a viva or on paper</label>
                            </div>
                        </div>
                        <div class="field-error">{{ $errors->first('hand_in') }}</div>
                        <div class="mt-2" x-show="handIn === 'link'" x-cloak>
                            <label for="submission_link" class="form-label small fw-semibold">Link</label>
                            <input type="url" id="submission_link" name="submission_link" maxlength="500" value="{{ old('submission_link', $activity->submission_link) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('submission_link')]) placeholder="https://forms.gle/...">
                            <div class="field-error">{{ $errors->first('submission_link') }}</div>
                        </div>
                        <div class="option-help">You give marks the same way in every case, also from the marks grid or a CSV import. An activity already held or due is added quietly, without notifying students.</div>
                    </div>
                    <div class="col-12" x-show="handIn === 'online'">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="allow_late" name="allow_late" value="1" @checked(old('allow_late', $activity->allow_late))>
                            <label class="form-check-label" for="allow_late">Accept late work after the due time (marked as late)</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_published" name="is_published" value="1" @checked(old('is_published', $activity->is_published))>
                            <label class="form-check-label" for="is_published">Published (students see it and are notified)</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-accent">{{ $activity->exists ? 'Save activity' : 'Create activity' }}</button>
    </form>
@endsection

@push('scripts')
    <script>
        // Due times are stored in UTC; show them in the instructor's own time zone.
        document.querySelectorAll('input.local-datetime[data-utc]').forEach((input) => {
            const date = new Date(input.dataset.utc);
            if (Number.isNaN(date.getTime())) return;
            const pad = (number) => String(number).padStart(2, '0');
            input.value = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
        });
    </script>
@endpush
