@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to attendance</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $marks = collect($marks)->map(fn ($mark) => $mark instanceof \App\Enums\Course\AttendanceMark ? $mark->value : $mark)->all();
        $isNew = $marks === [];
        $active = $entries->reject(fn ($entry) => $entry->isDropped());
        $initial = $active->mapWithKeys(fn ($entry) => [$entry->id => old('marks.'.$entry->id, $marks[$entry->id] ?? ($isNew ? 'present' : ''))])->all();
    @endphp

    <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3">
        <h2 class="h5 mb-0 me-auto">
            Attendance: {{ $classSession->held_on->format('l j F Y') }}
            <span class="text-secondary fw-normal small">{{ $classSession->timeLabel() }}{{ $classSession->room ? ' · '.$classSession->room : '' }}</span>
        </h2>
        @if ($classSession->lecture)
            <span class="small text-secondary">{{ $classSession->lecture->title }}</span>
        @endif
    </div>

    @error('marks')
        <div class="alert alert-danger small">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('instructor.courses.attendance.record', [$course, $classSession]) }}"
          x-data="{ marks: @js((object) $initial), all(value) { for (const id in this.marks) this.marks[id] = value; },
                    count(value) { return Object.values(this.marks).filter((mark) => mark === value).length; } }">
        @csrf
        @method('PUT')
        <div class="card" data-take-attendance>
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <span class="small me-auto">
                    <span class="text-success fw-semibold" x-text="count('present')"></span> present ·
                    <span class="text-danger fw-semibold" x-text="count('absent')"></span> absent ·
                    <span class="text-warning fw-semibold" x-text="count('leave')"></span> on leave
                </span>
                <button type="button" class="btn btn-sm btn-outline-success" @click="all('present')">All present</button>
                <button type="button" class="btn btn-sm btn-outline-danger" @click="all('absent')">All absent</button>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Sr.</th>
                            <th scope="col">Roll No</th>
                            <th scope="col">Name</th>
                            <th scope="col" class="text-end">Mark</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr @class(['row-dropped' => $entry->isDropped()]) data-take-row="{{ $entry->roll_number }}">
                                <td>{{ $loop->iteration }}</td>
                                <td class="font-monospace small">{{ $entry->roll_number }}</td>
                                <td>{{ $entry->name }}</td>
                                <td class="text-end text-nowrap">
                                    @if ($entry->isDropped())
                                        <span class="badge badge-dropped" title="Dropped {{ $entry->dropped_on->format('j M Y') }}">Dropped</span>
                                    @else
                                        <div class="btn-group btn-group-sm" role="radiogroup" aria-label="Attendance of {{ $entry->name }}">
                                            @foreach (\App\Enums\Course\AttendanceMark::cases() as $mark)
                                                <input type="radio" class="btn-check" name="marks[{{ $entry->id }}]" id="mark-{{ $entry->id }}-{{ $mark->value }}"
                                                       value="{{ $mark->value }}" x-model="marks[{{ $entry->id }}]" autocomplete="off">
                                                <label class="btn btn-outline-{{ $mark->tone() }}" for="mark-{{ $entry->id }}-{{ $mark->value }}" title="{{ $mark->label() }}">{{ $mark->code() }}</label>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-accent"><i class="bi bi-check2 me-1"></i>Save attendance</button>
                <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </div>
    </form>

    @unless ($isNew)
        <form method="POST" action="{{ route('instructor.courses.attendance.clear', [$course, $classSession]) }}" class="mt-3"
              data-confirm="Clear this class's attendance? It will no longer count as conducted.">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-link text-danger px-0">Clear attendance (the class did not take place)</button>
        </form>
    @endunless
@endsection
