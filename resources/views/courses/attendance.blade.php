@extends('layouts.app')

@section('title', 'Attendance · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container site-container" style="max-width: 1000px;">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Attendance']]" />

            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <h1 class="h3 mb-0 me-auto"><i class="bi bi-person-check me-2"></i>Your attendance</h1>
                <a href="{{ route('classroom.schedule', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-calendar-week me-1"></i>Schedule</a>
                <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-door-open me-1"></i>Classroom</a>
            </div>

            @if ($attendance === null)
                <div class="alert alert-warning" data-not-matched>
                    <strong>Your account isn't matched to the class list yet.</strong>
                    This happens when you joined with a different email from the one on the list. Send your teacher your
                    roll number and the email you signed up with ({{ auth()->user()->email }}); your attendance shows here once they match you.
                </div>
            @elseif ($attendance['row']['entry']->isDropped())
                <div class="alert alert-secondary">You are marked as dropped from this class, so no attendance is kept. Ask your teacher if this is a mistake.</div>
            @elseif ($attendance['classes']->isEmpty())
                <div class="alert alert-info">No attendance has been taken yet.</div>
            @else
                @php
                    $row = $attendance['row'];
                    $activities = $attendance['activities'];
                    $counts = collect($row['marks'])->filter()->countBy(fn ($mark) => $mark->value);
                    $offset = 0;
                @endphp

                <div class="card mb-4" data-attendance-summary>
                    <div class="card-body d-flex flex-wrap align-items-center gap-4">
                        <svg class="attendance-ring" viewBox="0 0 36 36" role="img" aria-label="{{ $row['percent'] === null ? 'Not marked yet' : 'Attendance '.\App\Services\Course\CourseAttendance::percentLabel($row['percent']).'%' }}">
                            <circle cx="18" cy="18" r="15.9" />
                            @foreach (\App\Enums\Course\AttendanceMark::cases() as $mark)
                                @if ($count = $counts->get($mark->value, 0))
                                    @php($share = round($count / $row['counted'] * 100, 3))
                                    <circle class="ring-{{ $mark->tone() }}" cx="18" cy="18" r="15.9" pathLength="100" transform="rotate(-90 18 18)"
                                            stroke-dasharray="{{ $share }} {{ 100 - $share }}" stroke-dashoffset="{{ -$offset }}" />
                                    @php($offset += $share)
                                @endif
                            @endforeach
                            <text x="18" y="18">{{ $row['percent'] === null ? '–' : \App\Services\Course\CourseAttendance::percentLabel($row['percent']).'%' }}</text>
                        </svg>
                        <div class="flex-grow-1">
                            <div class="fw-semibold">{{ $row['entry']->name }}</div>
                            <div class="small text-secondary font-monospace mb-3">{{ $row['entry']->roll_number }}</div>
                            <div class="d-flex flex-wrap gap-4">
                                @foreach (\App\Enums\Course\AttendanceMark::cases() as $mark)
                                    <div data-count="{{ $mark->value }}">
                                        <div class="h4 mb-0">{{ $counts->get($mark->value, 0) }}</div>
                                        <span class="badge bg-label-{{ $mark->tone() }}">{{ $mark->label() }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <div class="small text-secondary mt-3">
                                Present in {{ $row['presents'] }} of {{ $row['counted'] }} classes. Leave counts as absent.
                                @if ($row['percent'] !== null && $row['percent'] < 75)
                                    <span class="text-danger fw-semibold">Your attendance is below 75%.</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4" data-attendance-chart>
                    <div class="card-header"><h2 class="h6 mb-0">Class by class</h2></div>
                    <div class="card-body">
                        @foreach ($attendance['classes']->groupBy(fn ($class) => $class->held_on->format('F Y')) as $month => $monthClasses)
                            <h3 class="small text-secondary fw-semibold mb-2">{{ $month }}</h3>
                            <div class="attendance-tiles mb-4">
                                @foreach ($monthClasses as $class)
                                    @php($mark = $row['marks'][$class->id])
                                    <div @class(['attendance-tile small', 'tile-'.$mark?->tone() => $mark, 'has-activity' => isset($activities[$class->id])])>
                                        <span class="text-secondary">{{ $class->held_on->format('D') }}</span>
                                        <span class="fw-semibold fs-6">{{ $class->held_on->format('j') }}</span>
                                        <span>{{ $mark?->label() ?? '–' }}</span>
                                        @isset($activities[$class->id])
                                            <span>
                                                @foreach ($activities[$class->id] as $activity)
                                                    <i class="bi {{ $activity->typeIcon() }}" title="{{ $activity->activity_type }}: {{ $activity->title }}"></i>
                                                @endforeach
                                            </span>
                                        @endisset
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                        <div class="small text-secondary">@include('courses.partials.activity-key', ['activitiesByClass' => $activities])</div>
                    </div>
                </div>

                <div class="card" data-attendance-list>
                    <div class="card-header"><h2 class="h6 mb-0">Details, latest first</h2></div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($attendance['classes']->reverse() as $class)
                            @php($mark = $row['marks'][$class->id])
                            <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                                <span style="min-width: 8rem">{{ $class->held_on->format('D j M Y') }}</span>
                                <span class="me-auto">
                                    @foreach ($activities[$class->id] ?? [] as $activity)
                                        <a href="{{ route('classroom.activities.show', [$course, $activity]) }}" class="me-3"><i class="bi {{ $activity->typeIcon() }} me-1"></i>{{ $activity->activity_type }}: {{ $activity->title }}</a>
                                    @endforeach
                                </span>
                                @if ($mark)
                                    <span class="badge bg-label-{{ $mark->tone() }}">{{ $mark->label() }}</span>
                                @else
                                    <span class="text-secondary">Not marked</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </section>
@endsection
