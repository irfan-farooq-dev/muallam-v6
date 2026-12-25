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
                <div class="card mt-3" id="your-marks" style="scroll-margin-top: 6rem;" data-my-result>
                    <div class="card-header d-flex flex-wrap align-items-center gap-2">
                        <span class="h6 mb-0 me-auto">Your marks</span>
                        <span class="fw-semibold">{{ $myResult['row']['total'] === null ? '–' : $number($myResult['row']['total']) }} / {{ $number($myResult['weight']) }}</span>
                    </div>
                    <ul class="list-group list-group-flush small">
                        @foreach ($myResult['assessments'] as $part)
                            @php($cell = $myResult['row']['parts'][$part->id])
                            <li class="list-group-item">
                                <div class="d-flex gap-2">
                                    <span class="me-auto"><span class="fw-semibold">{{ $part->name }}</span> <span class="text-secondary">({{ $cell['detail'] }}{{ $part->held_on ? ', '.$part->held_on->format('j M Y') : '' }})</span></span>
                                    <span class="fw-semibold text-nowrap">{{ $cell['score'] === null ? '–' : $number($cell['score']) }} / {{ $number($part->weight) }}</span>
                                </div>
                                @if ($cell['items'] !== [])
                                    <ul class="list-unstyled mt-2 mb-0 ps-3">
                                        @foreach ($cell['items'] as $item)
                                            <li @class(['d-flex gap-2 py-1', 'text-secondary' => ! $item['counted']]) data-my-mark="{{ $item['title'] }}">
                                                <span class="me-auto">{{ $item['title'] }}@unless ($item['counted']) <span class="badge bg-label-secondary fw-normal">Not counted</span>@endunless</span>
                                                @if ($item['absent'])
                                                    <span @class(['text-nowrap', 'text-danger' => $item['counted']])>Absent{{ $item['note'] ? ' ('.$item['note'].')' : '' }}</span>
                                                @else
                                                    <span class="text-nowrap">{{ $number($item['obtained']) }} / {{ $number($item['total']) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($part->count_best && collect($cell['items'])->contains('counted', false))
                                        <div class="text-secondary ps-3 pt-1">Your best {{ $part->count_best }} count.</div>
                                    @endif
                                @endif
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

            @if ($myAttendance && $myAttendance['classes']->isNotEmpty() && ! $myAttendance['row']['entry']->isDropped())
                @php($myRow = $myAttendance['row'])
                <a href="{{ route('classroom.attendance', $course) }}" class="card mt-3 text-reset text-decoration-none" data-my-attendance>
                    <span class="card-body d-flex flex-wrap align-items-center gap-2">
                        <span class="h6 mb-0 me-auto">Your attendance</span>
                        <span class="small">
                            {{ $myRow['presents'] }} of {{ $myRow['counted'] }} classes
                            @if ($myRow['percent'] !== null)
                                · <span @class(['fw-semibold', 'text-danger' => $myRow['percent'] < 75])>{{ \App\Services\Course\CourseAttendance::percentLabel($myRow['percent']) }}%</span>
                            @endif
                        </span>
                        <span class="small text-secondary">See each day<i class="bi bi-arrow-right ms-1"></i></span>
                    </span>
                </a>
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
