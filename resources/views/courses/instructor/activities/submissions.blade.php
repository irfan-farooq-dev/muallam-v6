@extends('layouts.member')

@section('title', $activity->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.gradebook', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-table me-1"></i>Gradebook</a>
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
@endsection

@section('member_content')
    @php
        $total = (float) $activity->total_marks;
        $format = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
        $gradeErrors = $errors->grade;
    @endphp

    <div class="d-flex flex-wrap align-items-center gap-2 mb-4 small">
        <span class="badge bg-label-primary">{{ $activity->activity_type }}</span>
        <span class="text-secondary">{{ $course->title }} &middot; out of {{ $format($total) }}</span>
        @if ($activity->due_at)
            <span class="text-secondary">&middot; due <x-local-time :at="$activity->due_at" /></span>
        @endif
        @unless ($activity->is_published)
            <span class="badge bg-label-secondary">Hidden from students</span>
        @endunless
    </div>

    @php
        $droppedIds = $course->droppedUserIds();
    @endphp
    @forelse ($students as $student)
        @php
            $isDropped = in_array($student->id, $droppedIds, true);
            $submission = $submissions->get($student->id);
            $isThisForm = (string) old('student') === (string) $student->id;
        @endphp
        <div @class(['card mb-3', 'row-dropped' => $isDropped]) id="submission-{{ $submission?->id ?? 'student-'.$student->id }}">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <x-user-avatar :user="$student" :size="32" />
                    <div class="me-auto">
                        <div class="fw-semibold">{{ $student->name }}@if ($isDropped) <span class="badge badge-dropped">Dropped</span>@endif</div>
                        <div class="small text-secondary">
                            @if ($submission?->submitted_at)
                                Handed in <x-local-time :at="$submission->submitted_at" />
                            @elseif ($activity->requires_submission)
                                Nothing handed in yet
                            @else
                                Marked by you (no online hand-in)
                            @endif
                        </div>
                    </div>
                    @if ($submission)
                        <span @class(['badge', 'bg-label-warning' => $submission->status === \App\Enums\Course\SubmissionStatus::Late,
                            'bg-label-success' => $submission->status === \App\Enums\Course\SubmissionStatus::Graded,
                            'bg-label-info' => $submission->status === \App\Enums\Course\SubmissionStatus::Submitted,
                            'bg-label-danger' => $submission->status === \App\Enums\Course\SubmissionStatus::Resubmit])>{{ $submission->status->label() }}</span>
                        @if ($submission->obtained_marks !== null)
                            <span class="fw-semibold">{{ $submission->is_absent ? 'Absent'.($submission->absence_note ? ' ('.$submission->absence_note.')' : '') : $format($submission->obtained_marks).' / '.$format($total) }}</span>
                        @endif
                    @endif
                </div>

                @if ($submission?->submission_text)
                    <div class="submission-text border rounded p-3 small mb-2">{!! nl2br(e($submission->submission_text)) !!}</div>
                @endif
                @if ($submission?->file_path)
                    <a href="{{ route('classroom.activities.submission-file', [$course, $activity, $submission]) }}" class="small"><i class="bi bi-file-earmark-arrow-down me-1"></i>{{ $submission->original_name }}</a>
                @endif

                @if ($canEdit && ! $isDropped && ($submission || ! $activity->requires_submission))
                    <form method="POST" action="{{ route('instructor.courses.activities.grade', [$course, $activity, $student]) }}" class="row g-2 align-items-start mt-2">
                        @csrf
                        <input type="hidden" name="student" value="{{ $student->id }}">
                        <div class="col-sm-3 col-lg-2">
                            <div class="input-group input-group-sm">
                                <input type="number" name="obtained_marks" min="0" max="{{ $total }}" step="0.25" aria-label="Marks for {{ $student->name }}"
                                       value="{{ $isThisForm ? old('obtained_marks') : ($submission?->obtained_marks !== null && ! $submission->is_absent ? $format($submission->obtained_marks) : '') }}"
                                       @class(['form-control', 'is-invalid' => $isThisForm && $gradeErrors->has('obtained_marks')])>
                                <span class="input-group-text">/ {{ $format($total) }}</span>
                            </div>
                        </div>
                        <div class="col-sm-9 col-lg-7">
                            <textarea name="feedback" rows="1" maxlength="5000" aria-label="Feedback for {{ $student->name }}"
                                      @class(['form-control form-control-sm', 'is-invalid' => $isThisForm && $gradeErrors->has('feedback')])
                                      placeholder="Feedback for the student (optional)">{{ $isThisForm ? old('feedback') : $submission?->feedback }}</textarea>
                        </div>
                        <div class="col-lg-3 d-flex gap-1 flex-wrap">
                            <button type="submit" name="action" value="grade" class="btn btn-sm btn-accent">Save grade</button>
                            @if ($submission?->submitted_at)
                                <button type="submit" name="action" value="resubmit" class="btn btn-sm btn-outline-danger" title="Send it back with your feedback">Ask to redo</button>
                            @endif
                        </div>
                        @if ($isThisForm && $gradeErrors->any())
                            <div class="col-12 field-error">{{ $gradeErrors->first() }}</div>
                        @endif
                    </form>
                @endif
            </div>
        </div>
    @empty
        <div class="empty-state text-center text-secondary py-5">No students enrolled yet.</div>
    @endforelse
@endsection
