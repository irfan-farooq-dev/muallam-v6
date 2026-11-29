@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.gradebook', $course) }}" class="btn btn-outline-accent"><i class="bi bi-table me-1"></i>Gradebook</a>
    @if ($canEdit)
        <a href="{{ route('instructor.courses.activities.create', $course) }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New activity</a>
    @endif
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">Assignments, labs, quizzes and vivas: set the marks and due time, then grade what your {{ $studentsCount }} {{ \Illuminate\Support\Str::plural('student', $studentsCount) }} hand in.</p>

    <div class="card">
        @if ($activities->isEmpty())
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-clipboard-check display-6 d-block mb-3"></i>
                No activities yet.
                @if ($canEdit)
                    <div class="mt-3"><a href="{{ route('instructor.courses.activities.create', $course) }}" class="btn btn-accent">Set the first activity</a></div>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            @if ($canEdit)<th style="width: 90px;">Order</th>@endif
                            <th>Activity</th>
                            <th>Due</th>
                            <th class="text-end">Marks</th>
                            <th>Handed in</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($activities as $activity)
                            <tr>
                                @if ($canEdit)
                                    <td class="text-nowrap">
                                        @foreach (['up' => 'bi-chevron-up', 'down' => 'bi-chevron-down'] as $direction => $icon)
                                            <form method="POST" action="{{ route('instructor.courses.activities.move', [$course, $activity]) }}" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="direction" value="{{ $direction }}">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                        @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                                        aria-label="Move {{ $activity->title }} {{ $direction }}"><i class="bi {{ $icon }}"></i></button>
                                            </form>
                                        @endforeach
                                    </td>
                                @endif
                                <td style="min-width: 220px;">
                                    <span class="badge bg-label-primary me-1">{{ $activity->activity_type }}</span>
                                    @unless ($activity->is_published)
                                        <span class="badge bg-label-secondary me-1">Hidden</span>
                                    @endunless
                                    <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}" class="fw-semibold">{{ $activity->title }}</a>
                                    @if ($activity->section)
                                        <div class="small text-secondary">{{ $activity->section->title }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    @if ($activity->due_at)
                                        <x-local-time :at="$activity->due_at" />
                                        @if ($activity->isPastDue())
                                            <div class="text-secondary">{{ $activity->allow_late ? 'Late work allowed' : 'Closed' }}</div>
                                        @endif
                                    @else
                                        <span class="text-secondary">No due time</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $activity->total_marks, 2), '0'), '.') }}</td>
                                <td class="small">
                                    @if ($activity->requires_submission)
                                        {{ $activity->submissions_count }} / {{ $studentsCount }}
                                        <span class="text-secondary">&middot; {{ $activity->graded_count }} graded</span>
                                    @else
                                        <span class="text-secondary">Nothing to hand in</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}" class="btn btn-sm btn-outline-accent" title="Grade"><i class="bi bi-check2-square"></i></a>
                                    @if ($canEdit)
                                        <a href="{{ route('instructor.courses.activities.edit', [$course, $activity]) }}" class="btn btn-sm btn-outline-accent" aria-label="Edit {{ $activity->title }}"><i class="bi bi-pencil"></i></a>
                                        <form method="POST" action="{{ route('instructor.courses.activities.destroy', [$course, $activity]) }}" class="d-inline"
                                              onsubmit="return confirm(@js('Delete "'.$activity->title.'" and everything students handed in for it?'))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $activity->title }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
