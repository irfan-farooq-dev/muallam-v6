@extends('layouts.app')

@section('title', 'Schedule · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container site-container" style="max-width: 1000px;">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Schedule']]" />

            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <h1 class="h3 mb-0 me-auto"><i class="bi bi-calendar-week me-2"></i>Class schedule</h1>
                @if ($canManage && auth()->user()->can('update', $course))
                    <a href="{{ route('instructor.courses.schedule', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-pencil me-1"></i>Edit schedule</a>
                @endif
                <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-door-open me-1"></i>Classroom</a>
            </div>

            <div class="row g-4 mb-2">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-body small">
                            <div class="fw-semibold mb-1">{{ $course->title }}{{ $course->code ? ' ('.$course->code.')' : '' }}</div>
                            @if ($course->classDetailsLabel())
                                <div class="text-secondary">{{ $course->classDetailsLabel() }}</div>
                            @endif
                            <div class="text-secondary">With {{ $course->instructor->name }}</div>
                            @if ($timetable->isNotEmpty())
                                <div class="mt-2"><span class="fw-semibold">Weekly:</span> {{ $timetable->map->label()->implode(', ') }}</div>
                            @endif
                            @if ($course->academicTerm)
                                <div><span class="fw-semibold">Term:</span> {{ $course->academicTerm->name }} ({{ $course->academicTerm->datesLabel() }})</div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100" data-next-class>
                        <div class="card-body small">
                            <div class="fw-semibold mb-1"><i class="bi bi-calendar-event me-1"></i>Next class</div>
                            @if ($nextClass)
                                <div class="fs-6">{{ $nextClass->held_on->format('l j F') }}, {{ $nextClass->timeLabel() }}</div>
                                @if ($nextClass->room)
                                    <div class="text-secondary">{{ $nextClass->room }}</div>
                                @endif
                                @if ($nextClass->lecture)
                                    <a href="{{ route('classroom.show', [$course, $nextClass->lecture]) }}">{{ $nextClass->lecture->title }}</a>
                                @endif
                            @else
                                <div class="text-secondary">No more classes are scheduled.</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if ($myResult)
                @php($number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value))
                <div class="card mt-3" data-my-result>
                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <span class="h6 mb-0 me-auto">Your marks</span>
                        <span class="fw-semibold">{{ $myResult['row']['total'] === null ? '–' : $number($myResult['row']['total']) }} / {{ $number($myResult['weight']) }}</span>
                    </div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($myResult['assessments'] as $part)
                            @php($cell = $myResult['row']['parts'][$part->id])
                            <li class="list-group-item d-flex gap-2">
                                <span class="me-auto">{{ $part->name }} <span class="text-secondary">({{ $cell['detail'] }})</span></span>
                                <span>{{ $cell['score'] === null ? '–' : $number($cell['score']) }} / {{ $number($part->weight) }}</span>
                            </li>
                        @endforeach
                        @if ($myResult['sessionalWeight'] > 0)
                            <li class="list-group-item d-flex gap-2 text-secondary">
                                <span class="me-auto">Sessional (all categories)</span>
                                <span>{{ $myResult['row']['sessional'] === null ? '–' : $number($myResult['row']['sessional']) }} / {{ $number($myResult['sessionalWeight']) }}</span>
                            </li>
                        @endif
                    </ul>
                </div>
            @endif

            @if ($myAttendance && $myAttendance['classes']->isNotEmpty())
                @php($myRow = $myAttendance['row'])
                <details class="card mt-3" data-my-attendance>
                    <summary class="card-header d-flex flex-wrap align-items-center gap-2">
                        <span class="h6 mb-0 me-auto">Your attendance</span>
                        <span class="small">
                            {{ $myRow['presents'] }} of {{ $myRow['counted'] }} classes
                            @if ($myRow['percent'] !== null)
                                · <span @class(['fw-semibold', 'text-danger' => $myRow['percent'] < 75])>{{ \App\Services\Course\CourseAttendance::percentLabel($myRow['percent']) }}%</span>
                            @endif
                        </span>
                    </summary>
                    <ul class="list-group list-group-flush small">
                        @foreach ($myAttendance['classes']->reverse() as $class)
                            @php($mark = $myRow['marks'][$class->id] ?? null)
                            <li class="list-group-item d-flex gap-2">
                                <span class="me-auto">{{ $class->held_on->format('D j M Y') }}</span>
                                @if ($mark instanceof \App\Enums\Course\AttendanceMark)
                                    <span class="badge bg-label-{{ $mark->tone() }}">{{ $mark->label() }}</span>
                                @elseif ($mark)
                                    <span class="badge bg-label-secondary">NA</span>
                                @else
                                    <span class="text-secondary">Not marked</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            @if ($course->academicTerm && $course->academicTerm->events->isNotEmpty())
                <details class="card mb-4 mt-3" data-term-calendar>
                    <summary class="card-header"><span class="h6">Semester calendar</span></summary>
                    <ul class="list-group list-group-flush small">
                        @foreach ($course->academicTerm->events as $event)
                            <li class="list-group-item d-flex flex-wrap gap-2">
                                <span class="text-secondary text-nowrap" style="min-width: 10rem">{{ $event->datesLabel() }}</span>
                                <span>{{ $event->title }}</span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            <div class="mt-3">
                @include('courses.partials.class-plan', ['plan' => $plan, 'course' => $course, 'manage' => false])
            </div>
        </div>
    </section>
@endsection
