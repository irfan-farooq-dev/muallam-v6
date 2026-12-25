@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to attendance</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $classes = $attendance['classes']->load('lecture:id,title');
        $activities = $attendance['activities'];
        $initial = $classes->mapWithKeys(fn ($class) => [$class->id => old('marks.'.$class->id, $attendance['row']['marks'][$class->id]?->value ?? '')])->all();
    @endphp

    <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
        <h2 class="h5 mb-0 me-auto">{{ $entry->name }} <span class="text-secondary fw-normal small font-monospace">{{ $entry->roll_number }}</span></h2>
        <a href="{{ route('instructor.courses.results.student', [$course, $entry]) }}" class="small">Marks sheet</a>
    </div>

    @if ($entry->isDropped())
        <div class="alert alert-danger">This student is marked as dropped, so they need no attendance. Undo the drop on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> tab first.</div>
    @elseif ($classes->isEmpty())
        <div class="alert alert-info">No attendance has been taken yet. Take it for a class first on the <a href="{{ route('instructor.courses.attendance', $course) }}">Attendance</a> page.</div>
    @else
        @error('marks')
            <div class="alert alert-danger small">{{ $message }}</div>
        @enderror

        <form method="POST" action="{{ route('instructor.courses.attendance.student.record', [$course, $entry]) }}"
              x-data="{ marks: @js((object) $initial), count(value) { return Object.values(this.marks).filter((mark) => mark === value).length; },
                        all(value) { for (const id in this.marks) this.marks[id] = value; },
                        fill(value) { for (const id in this.marks) this.marks[id] ||= value; },
                        percent() { const marked = Object.keys(this.marks).length - this.count(''); return marked ? Math.round(this.count('present') / marked * 10000) / 100 + '%' : '–'; } }">
            @csrf
            @method('PUT')
            <div class="card" data-student-attendance>
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <span class="small me-auto">
                        <span class="text-success fw-semibold" x-text="count('present')"></span> present ·
                        <span class="text-danger fw-semibold" x-text="count('absent')"></span> absent ·
                        <span class="text-warning fw-semibold" x-text="count('leave')"></span> on leave ·
                        <span class="fw-semibold" x-text="count('')"></span> not marked ·
                        <span class="fw-semibold" x-text="percent()"></span>
                    </span>
                    <button type="button" class="btn btn-sm btn-outline-success" @click="all('present')">All present</button>
                    <button type="button" class="btn btn-sm btn-outline-danger" @click="all('absent')">All absent</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="fill('present')" x-show="count('') > 0 && count('') < Object.keys(marks).length">Not marked → present</button>
                </div>
                @foreach ($classes->groupBy(fn ($class) => $class->held_on->format('F Y')) as $month => $monthClasses)
                    <div class="px-4 pt-3 pb-1 small fw-semibold text-secondary">{{ $month }}</div>
                    <ul class="list-group list-group-flush">
                        @foreach ($monthClasses as $class)
                            <li class="list-group-item d-flex flex-wrap align-items-center gap-2" data-student-class="{{ $class->id }}">
                                <span class="me-auto">
                                    <span class="fw-semibold">{{ $class->held_on->format('D j M') }}</span>
                                    <span class="text-secondary small">{{ $class->timeLabel() }}</span>
                                    @if ($class->lecture)
                                        <span class="d-block small text-secondary">{{ $class->lecture->title }}</span>
                                    @endif
                                    @foreach ($activities[$class->id] ?? [] as $activity)
                                        <span class="d-block small text-secondary"><i class="bi {{ $activity->typeIcon() }} me-1" aria-hidden="true"></i>{{ $activity->title }}</span>
                                    @endforeach
                                </span>
                                <span class="btn-group btn-group-sm" role="radiogroup" aria-label="Attendance on {{ $class->held_on->format('j F Y') }}">
                                    @foreach (\App\Enums\Course\AttendanceMark::cases() as $mark)
                                        <input type="radio" class="btn-check" name="marks[{{ $class->id }}]" id="class-{{ $class->id }}-{{ $mark->value }}"
                                               value="{{ $mark->value }}" x-model="marks[{{ $class->id }}]" autocomplete="off">
                                        <label class="btn btn-outline-{{ $mark->tone() }}" for="class-{{ $class->id }}-{{ $mark->value }}" title="{{ $mark->label() }}">{{ $mark->code() }}</label>
                                    @endforeach
                                    <input type="radio" class="btn-check" name="marks[{{ $class->id }}]" id="class-{{ $class->id }}-none" value="" x-model="marks[{{ $class->id }}]" autocomplete="off">
                                    <label class="btn btn-outline-secondary" for="class-{{ $class->id }}-none" title="Not marked: doesn't count for this student">–</label>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
                <div class="card-body d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-accent"><i class="bi bi-check2 me-1"></i>Save attendance</button>
                    <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </div>
        </form>
        <p class="small text-secondary mt-2">Classes left at “–” don't count for or against this student.</p>
    @endif

    @if ($notTaken->isNotEmpty() && ! $entry->isDropped())
        <p class="small text-secondary mt-3" data-not-taken>
            Not listed, because attendance was not taken for the class:
            @foreach ($notTaken as $class)
                <a href="{{ route('instructor.courses.attendance.take', [$course, $class]) }}">{{ $class->held_on->format('D j M') }}</a>{{ $loop->last ? '.' : ',' }}
            @endforeach
        </p>
    @endif
@endsection
