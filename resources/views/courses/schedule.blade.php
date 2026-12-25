@extends('layouts.app')

@section('title', 'Schedule · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    @php
        $today = \Carbon\CarbonImmutable::today();
        $sessions = collect($plan)->flatMap(fn (array $group) => $group['rows'])->pluck('session');
        $classes = $sessions->reject->isCancelled();
        $held = $classes->filter(fn ($session) => $session->held_on->lessThan($today) || ($session->held_on->equalTo($today) && ! $nextClass?->is($session)))->count();
        $heldShare = $classes->isEmpty() ? 0 : round($held / $classes->count() * 100, 2);
        $events = $course->academicTerm?->events ?? collect();
    @endphp
    <section class="section classroom">
        <div class="container-fluid site-container classroom-page">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Schedule']]" />

            <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                <h1 class="h3 mb-0 me-auto"><i class="bi bi-calendar-week me-2"></i>Class schedule</h1>
                @include('courses.partials.classroom-pages', ['current' => 'schedule'])
                @if ($canManage && auth()->user()->can('update', $course))
                    <a href="{{ route('instructor.courses.schedule', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-pencil me-1"></i>Edit schedule</a>
                @endif
            </div>

            <div class="row g-4">
                <div class="col-lg-4 order-lg-2">
                    <div class="card mb-4" data-next-class>
                        <div class="card-body">
                            <h2 class="h6 mb-2"><i class="bi bi-calendar-event me-1"></i>Next class</h2>
                            @if ($nextClass)
                                <div>{{ $nextClass->held_on->format('l j F') }}, {{ $nextClass->timeLabel() }}</div>
                                @if ($nextClass->room)
                                    <div class="small text-secondary">{{ $nextClass->room }}</div>
                                @endif
                                @if ($nextClass->lecture)
                                    <a href="{{ route('classroom.show', [$course, $nextClass->lecture]) }}" class="small">{{ $nextClass->lecture->title }}</a>
                                @endif
                            @else
                                <div class="small text-secondary">No more classes are scheduled.</div>
                            @endif
                        </div>
                    </div>

                    @if ($classes->isNotEmpty())
                        <div class="card mb-4" data-schedule-summary>
                            <div class="card-body d-flex align-items-center gap-3">
                                <svg class="attendance-ring attendance-ring-sm flex-shrink-0" viewBox="0 0 36 36" role="img" aria-label="{{ $held }} of {{ $classes->count() }} classes held">
                                    <circle cx="18" cy="18" r="15.9" />
                                    @if ($held > 0)
                                        <circle class="ring-success" cx="18" cy="18" r="15.9" pathLength="100" transform="rotate(-90 18 18)" stroke-dasharray="{{ $heldShare }} {{ 100 - $heldShare }}" />
                                    @endif
                                    <text x="18" y="18">{{ $held }}/{{ $classes->count() }}</text>
                                </svg>
                                <div class="small">
                                    <div class="fw-semibold">{{ $held }} of {{ $classes->count() }} classes held</div>
                                    @if ($timetable->isNotEmpty())
                                        <div class="text-secondary">{{ $timetable->map->label()->implode(', ') }}</div>
                                    @endif
                                    @if ($course->academicTerm)
                                        <div class="text-secondary">{{ $course->academicTerm->name }}, {{ $course->academicTerm->datesLabel() }}</div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($events->isNotEmpty())
                        <div class="card mb-4" data-term-calendar>
                            <div class="card-header"><h2 class="h6 mb-0">Semester calendar</h2></div>
                            <ul class="list-group list-group-flush small">
                                @foreach ($events as $event)
                                    <li class="list-group-item">
                                        <div>{{ $event->title }}</div>
                                        <div class="text-secondary">{{ $event->datesLabel() }}</div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <div class="col-lg-8 order-lg-1">
                    @include('courses.partials.class-plan', ['plan' => $plan, 'course' => $course, 'manage' => false])
                </div>
            </div>
        </div>
    </section>
@endsection
