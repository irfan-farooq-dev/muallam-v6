@extends('layouts.app')

@section('title', $activity->title.' · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    @php
        $format = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        $class = $details['class'];
        $facts = array_filter([
            'Held on' => $class?->held_on->format('l j F Y'),
            'Time' => $class?->timeLabel(),
            'Room' => $class?->room,
            'Module' => $activity->section?->title,
            'Total marks' => $format($activity->total_marks),
            'Course' => $course->title.($course->code ? ' ('.$course->code.')' : ''),
            'Teacher' => $course->instructor->name,
        ]);
    @endphp

    <section class="section">
        <div class="container-fluid site-container">
            <x-breadcrumbs class="mb-3" :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], [$activity->title]]" />

            <div class="row g-4 gx-lg-5">
                <div class="col-lg-8 col-xxl-9">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-label-primary">{{ $activity->activity_type }}</span>
                        @if ($activity->section)
                            <span class="small text-secondary">{{ $activity->section->title }}</span>
                        @endif
                        @if ($canManage && ! $activity->is_published)
                            <span class="badge bg-label-secondary">Hidden from students</span>
                        @endif
                    </div>
                    <h1 class="h3 mb-3">{{ $activity->title }}</h1>

                    @if ($activity->instructions)
                        <div class="post-content mb-4">{!! nl2br(e($activity->instructions)) !!}</div>
                    @endif

                    @if ($activity->attachment_path)
                        <p><i class="bi bi-paperclip me-1"></i><a href="{{ route('classroom.activities.attachment', [$course, $activity]) }}">{{ $activity->attachment_name }}</a></p>
                    @endif
                    @if ($activity->post && Gate::allows('view', $activity->post))
                        <p><i class="bi bi-journal-text me-1"></i>Reading: <a href="{{ route('posts.show', $activity->post) }}" target="_blank">{{ $activity->post->title }}</a></p>
                    @endif

                    @if ($submission?->status === \App\Enums\Course\SubmissionStatus::Graded || $submission?->status === \App\Enums\Course\SubmissionStatus::Resubmit)
                        <div @class(['alert mt-4', 'alert-success' => $submission->status === \App\Enums\Course\SubmissionStatus::Graded && ! $submission->is_absent, 'alert-warning' => $submission->status === \App\Enums\Course\SubmissionStatus::Resubmit || $submission->is_absent]) data-grade>
                            @if ($submission->status === \App\Enums\Course\SubmissionStatus::Graded)
                                @php($share = $activity->total_marks > 0 ? min(100, round($submission->obtained_marks / $activity->total_marks * 100, 1)) : 0)
                                <div class="fw-semibold fs-5 mb-1"><i class="bi bi-award me-1"></i>{{ $submission->is_absent ? 'Absent'.($submission->absence_note ? ' ('.$submission->absence_note.')' : '').': 0' : $format($submission->obtained_marks) }} / {{ $format($activity->total_marks) }}
                                    @unless ($submission->is_absent) <span class="small fw-normal">({{ $format($share) }}%)</span> @endunless
                                </div>
                                @unless ($submission->is_absent)
                                    <div class="progress mt-2 mb-1" style="height: 6px" aria-hidden="true"><div class="progress-bar bg-{{ $share >= 75 ? 'success' : ($share >= 50 ? 'warning' : 'danger') }}" style="width: {{ $share }}%"></div></div>
                                @endunless
                            @else
                                <div class="fw-semibold mb-1"><i class="bi bi-arrow-repeat me-1"></i>Your instructor asked you to redo this.</div>
                            @endif
                            @if ($submission->feedback)
                                <div>{!! nl2br(e($submission->feedback)) !!}</div>
                            @endif
                        </div>
                    @endif

                    @if (! $canManage && $activity->marks_hidden)
                        <div class="alert alert-info mt-4" data-marks-hidden><i class="bi bi-lock me-1"></i>Your teacher hasn't shown the marks yet.</div>
                    @elseif (! $canManage && $submission === null && $activity->wasAlreadyHeld())
                        <div class="alert alert-info mt-4" data-no-marks>No marks for you yet. Ask your teacher if you took part.</div>
                    @endif

                    <div class="card mt-4" data-activity-details>
                        <div class="card-header"><h2 class="h6 mb-0">About this {{ mb_strtolower($activity->activity_type) }}</h2></div>
                        <ul class="list-group list-group-flush small">
                            @foreach ($facts as $label => $value)
                                <li class="list-group-item d-flex gap-3"><span class="text-secondary" style="min-width: 8.5rem">{{ $label }}</span><span class="fw-semibold">{{ $value }}</span></li>
                            @endforeach
                            @if ($class?->lecture)
                                <li class="list-group-item d-flex gap-3"><span class="text-secondary" style="min-width: 8.5rem">Lesson that day</span><a href="{{ route('classroom.show', [$course, $class->lecture]) }}">{{ $class->lecture->title }}</a></li>
                            @endif
                            @if ($details['attendance'])
                                <li class="list-group-item d-flex gap-3"><span class="text-secondary" style="min-width: 8.5rem">Your attendance</span><span class="badge bg-label-{{ $details['attendance']->tone() }}">{{ $details['attendance']->label() }}</span></li>
                            @endif
                            @if ($details['part'])
                                <li class="list-group-item d-flex gap-3" data-counts-in><span class="text-secondary" style="min-width: 8.5rem">Counts in</span>
                                    <span><a href="{{ route('classroom.marks', $course) }}">{{ $details['part'] }}</a>@if ($details['best']), best {{ $details['best'] }}@endif
                                        @if ($details['counted'] !== null)
                                            <span class="badge bg-label-{{ $details['counted'] ? 'success' : 'secondary' }} ms-1">{{ $details['counted'] ? 'Counted' : 'Not counted' }}</span>
                                        @endif
                                    </span></li>
                            @endif
                        </ul>
                    </div>

                    @if ($activity->submission_link && ! $canManage)
                        <div class="card mt-4" id="hand-in" data-hand-in-link>
                            <div class="card-body">
                                <h2 class="h5 mb-2">Your work</h2>
                                <p class="small text-secondary">Hand in your work on the form your instructor set up; your marks appear here once they are entered.</p>
                                <a href="{{ $activity->submission_link }}" target="_blank" rel="noopener noreferrer" class="btn btn-accent"><i class="bi bi-box-arrow-up-right me-1"></i>Open the hand-in form</a>
                            </div>
                        </div>
                    @endif

                    @if ($activity->requires_submission && ! $canManage)
                        <div class="card mt-4" id="hand-in">
                            <div class="card-body">
                                <h2 class="h5 mb-3">Your work</h2>

                                @if ($submission?->submitted_at)
                                    <p class="small text-secondary">
                                        Handed in <x-local-time :at="$submission->submitted_at" />{{ $submission->status === \App\Enums\Course\SubmissionStatus::Late ? ' (late)' : '' }}.
                                    </p>
                                @endif

                                @if ($canSubmit)
                                    <form method="POST" action="{{ route('classroom.activities.submit', [$course, $activity]) }}" enctype="multipart/form-data" novalidate x-data="{ removeFile: false }">
                                        @csrf
                                        <label for="submission_text" class="form-label fw-semibold">Answer <span class="text-secondary fw-normal">(and/or attach a file)</span></label>
                                        <textarea id="submission_text" name="submission_text" rows="8" maxlength="{{ \App\Http\Requests\Course\SubmitActivityRequest::TEXT_MAX }}"
                                                  @class(['form-control', 'is-invalid' => $errors->has('submission_text')])>{{ old('submission_text', $submission?->submission_text) }}</textarea>
                                        <div class="field-error">{{ $errors->first('submission_text') }}</div>

                                        @if ($submission?->file_path)
                                            <div class="small mt-3" x-show="!removeFile">
                                                <i class="bi bi-paperclip me-1"></i><a href="{{ route('classroom.activities.submission-file', [$course, $activity, $submission]) }}">{{ $submission->original_name }}</a>
                                                <button type="button" class="btn btn-sm btn-link text-danger" @click="removeFile = true">Remove</button>
                                            </div>
                                        @endif
                                        <input type="hidden" name="remove_file" :value="removeFile ? 1 : 0">
                                        <label for="file" class="form-label fw-semibold mt-3">File <span class="text-secondary fw-normal">(optional)</span></label>
                                        <input type="file" id="file" name="file" @class(['form-control', 'is-invalid' => $errors->has('file')])
                                               accept="{{ collect(config('muallam.course_material_types'))->map(fn ($type) => '.'.$type)->implode(',') }}">
                                        <div class="field-error">{{ $errors->first('file') }}</div>

                                        <button type="submit" class="btn btn-accent mt-3">{{ $submission ? 'Update my work' : 'Hand in' }}</button>
                                        @if ($activity->isPastDue())
                                            <span class="small text-warning-emphasis ms-2">The due time has passed; it will be marked late.</span>
                                        @endif
                                    </form>
                                @else
                                    @if ($submission?->submission_text)
                                        <div class="submission-text border rounded p-3 small mb-2">{!! nl2br(e($submission->submission_text)) !!}</div>
                                    @endif
                                    @if ($submission?->file_path)
                                        <p class="small"><i class="bi bi-paperclip me-1"></i><a href="{{ route('classroom.activities.submission-file', [$course, $activity, $submission]) }}">{{ $submission->original_name }}</a></p>
                                    @endif
                                    <p class="small text-secondary mb-0">
                                        @if ($submission?->status === \App\Enums\Course\SubmissionStatus::Graded)
                                            It has been graded, so it can't be changed.
                                        @elseif ($activity->isPastDue())
                                            The due time has passed and late work isn't accepted.
                                        @else
                                            Handing in is closed.
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>

                <aside class="col-lg-4 col-xxl-3 page-sidebar">
                    <div class="card sidebar-box">
                        <div class="card-body small">
                            <ul class="list-unstyled course-facts mb-3">
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Marks</span><strong>{{ $format($activity->total_marks) }}</strong></li>
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Due</span>
                                    <strong>@if ($activity->due_at)<x-local-time :at="$activity->due_at" />@else No due time @endif</strong></li>
                                @if ($activity->due_at)
                                    <li class="d-flex justify-content-between py-2"><span class="text-secondary">Late work</span><strong>{{ $activity->allow_late ? 'Accepted' : 'Not accepted' }}</strong></li>
                                @endif
                                @if ($submission)
                                    <li class="d-flex justify-content-between py-2"><span class="text-secondary">Status</span><strong>{{ $submission->status->label() }}</strong></li>
                                @endif
                            </ul>
                            <a href="{{ route('classroom.show', $course) }}" class="btn btn-outline-accent w-100"><i class="bi bi-arrow-left me-1"></i>Back to the classroom</a>
                            @if ($canManage)
                                <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}" class="btn btn-outline-accent w-100 mt-2"><i class="bi bi-check2-square me-1"></i>Grade</a>
                            @endif
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>
@endsection
