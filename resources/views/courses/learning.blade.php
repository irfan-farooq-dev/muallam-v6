@extends('layouts.member')

@section('title', 'My learning')

@section('page_actions')
    <a href="{{ route('courses.index') }}" class="btn btn-accent"><i class="bi bi-search me-1"></i>Find a course</a>
@endsection

@section('member_content')
    @include('courses.partials.suggested-courses')

    @if ($upcoming->isNotEmpty())
        <div class="card mb-4" data-upcoming>
            <div class="card-header"><h3 class="card-title mb-0"><i class="bi bi-calendar-event me-1"></i>Upcoming classes</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($upcoming as $lecture)
                    <a href="{{ route('classroom.show', [$lecture->section->course, $lecture]) }}" class="list-group-item list-group-item-action px-4 py-3 d-flex flex-wrap align-items-center gap-2">
                        <span class="me-auto">
                            <span class="fw-semibold d-block">{{ $lecture->title }}</span>
                            <span class="small text-secondary">{{ $lecture->section->course->title }}</span>
                        </span>
                        <span class="badge bg-label-info"><x-local-time :at="$lecture->scheduled_at" /></span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @if ($dueSoon->isNotEmpty())
        <div class="card mb-4" data-due-soon>
            <div class="card-header"><h3 class="card-title mb-0"><i class="bi bi-clipboard-check me-1"></i>Due soon</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($dueSoon as $activity)
                    <a href="{{ route('classroom.activities.show', [$activity->course, $activity]) }}" class="list-group-item list-group-item-action px-4 py-3 d-flex flex-wrap align-items-center gap-2">
                        <span class="me-auto">
                            <span class="fw-semibold d-block">{{ $activity->title }}</span>
                            <span class="small text-secondary">{{ $activity->activity_type }} &middot; {{ $activity->course->title }}</span>
                        </span>
                        <span class="badge bg-label-warning">due <x-local-time :at="$activity->due_at" /></span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    @php
        $groups = [
            ['title' => 'Current courses', 'items' => $current, 'empty' => "You aren't enrolled in a course right now."],
            ['title' => 'Waiting for approval', 'items' => $pending, 'empty' => null],
            ['title' => 'Completed', 'items' => $finished, 'empty' => null],
            ['title' => 'Earlier', 'items' => $past, 'empty' => null],
        ];
    @endphp

    @foreach ($groups as $group)
        @if ($group['items']->isNotEmpty() || $group['empty'])
            <div class="card mb-4">
                <div class="card-header"><h3 class="card-title mb-0">{{ $group['title'] }}</h3></div>
                @if ($group['items']->isEmpty())
                    <div class="card-body text-secondary">
                        {{ $group['empty'] }} <a href="{{ route('courses.index') }}">Browse courses</a>
                    </div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($group['items'] as $enrollment)
                            @php($course = $enrollment->course)
                            <div class="list-group-item px-4 py-3 d-flex flex-wrap align-items-center gap-3">
                                <div class="me-auto" style="min-width: 0;">
                                    <a href="{{ route('courses.show', $course) }}" class="fw-semibold">{{ $course->title }}</a>
                                    <div class="small text-secondary">
                                        {{ $course->instructor->name }}
                                        @if ($course->datesLabel())
                                            &middot; {{ \Illuminate\Support\Str::lcfirst($course->datesLabel()) }}
                                        @endif
                                    </div>
                                    @if (($summary = $progress[$enrollment->id] ?? null) && $summary['total'] > 0)
                                        <div class="d-flex align-items-center gap-2 mt-2 learning-progress">
                                            <div class="progress flex-grow-1" role="progressbar" aria-label="Progress in {{ $course->title }}" aria-valuenow="{{ $summary['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px; max-width: 220px">
                                                <div class="progress-bar" style="width: {{ $summary['percent'] }}%"></div>
                                            </div>
                                            <span class="small text-secondary">{{ $summary['done'] }}/{{ $summary['total'] }} lessons</span>
                                        </div>
                                    @endif
                                    @if ($enrollment->note && in_array($enrollment->status, [\App\Enums\Course\EnrollmentStatus::Rejected, \App\Enums\Course\EnrollmentStatus::Cancelled], true))
                                        <div class="small text-secondary mt-1"><i class="bi bi-chat-left-text me-1"></i>{{ $enrollment->note }}</div>
                                    @endif
                                </div>
                                @if ($enrollment->isCompleted())
                                    <span class="badge bg-label-success"><i class="bi bi-trophy me-1"></i>Finished</span>
                                @else
                                    <x-course-status-badge :course="$course" />
                                @endif
                                @if ($enrollment->certificate && ! $enrollment->certificate->isRevoked())
                                    <a href="{{ route('certificates.show', $enrollment->certificate->code) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-patch-check me-1"></i>Certificate</a>
                                @endif
                                @if ($enrollment->status === \App\Enums\Course\EnrollmentStatus::Approved)
                                    @if ($course->isSelfPaced() && $enrollment->last_lecture_id)
                                        <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-accent"><i class="bi bi-play-fill me-1"></i>Continue</a>
                                    @else
                                        <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-accent"><i class="bi bi-door-open me-1"></i>Classroom</a>
                                    @endif
                                @else
                                    <span class="badge bg-label-secondary">{{ $enrollment->status->label() }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    @endforeach
@endsection
