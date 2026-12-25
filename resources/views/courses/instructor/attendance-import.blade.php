@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to attendance</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $toSave = collect($sheet['dates'])->reject(fn ($date) => $date['future']);
        $newClasses = $toSave->whereNull('class')->count();
        $markCount = collect($sheet['marks'])->sum(fn ($byDate) => count($byDate));
        $dropouts = $sheet['dropouts'] ?? [];
    @endphp

    <h2 class="h5 mb-3">Check the attendance import</h2>

    <div class="card mb-4" data-import-summary>
        <ul class="list-group list-group-flush">
            <li class="list-group-item"><strong>{{ $sheet['students'] }}</strong> students matched by roll number, <strong>{{ $markCount }}</strong> marks.</li>
            <li class="list-group-item">
                <strong>{{ $toSave->count() }}</strong> class dates{{ $newClasses ? ', of which '.$newClasses.' are not on the schedule and will be added as new classes' : ', all on the schedule' }}.
            </li>
            @if (collect($sheet['dates'])->where('future', true)->isNotEmpty())
                <li class="list-group-item text-warning">Dates still to come are skipped: {{ collect($sheet['dates'])->where('future', true)->map(fn ($date) => \Carbon\CarbonImmutable::parse($date['date'])->format('j M Y'))->implode(', ') }}.</li>
            @endif
            @if ($dropouts !== [])
                <li class="list-group-item" data-import-dropouts>
                    <strong>{{ count($dropouts) }}</strong> {{ \Illuminate\Support\Str::plural('student', count($dropouts)) }} with NA on {{ \App\Services\Course\AttendanceImport::DROPOUT_NA_COUNT }} or more dates
                    will be marked as dropped (from their first NA date) and need no attendance:
                    {{ collect($dropouts)->map(fn ($dropout) => $dropout['roll'].' '.$dropout['name'])->implode(', ') }}.
                </li>
            @endif
            @if ($sheet['unknown'] !== [])
                <li class="list-group-item text-warning" data-import-unknown>Not on the roster, skipped: {{ implode(', ', $sheet['unknown']) }}.</li>
            @endif
            @if ($sheet['unclear'] !== [])
                <li class="list-group-item text-warning" data-import-unclear>
                    {{ count($sheet['unclear']) }} {{ \Illuminate\Support\Str::plural('cell', count($sheet['unclear'])) }} could not be read and stay empty:
                    {{ implode('; ', array_slice($sheet['unclear'], 0, 10)) }}{{ count($sheet['unclear']) > 10 ? '…' : '' }}
                </li>
            @endif
        </ul>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title mb-0">Class dates</h3></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead>
                    <tr><th scope="col">Date</th><th scope="col">Class</th><th scope="col" class="text-end">Marks</th></tr>
                </thead>
                <tbody>
                    @foreach ($sheet['dates'] as $date)
                        <tr @class(['text-secondary' => $date['future']])>
                            <td>{{ \Carbon\CarbonImmutable::parse($date['date'])->format('D j M Y') }}</td>
                            <td>
                                @if ($date['future'])
                                    Still to come: skipped
                                @elseif ($date['class'])
                                    On the schedule ({{ $date['class'] }})
                                @else
                                    <span class="badge bg-label-info">New class</span>
                                @endif
                            </td>
                            <td class="text-end">{{ collect($sheet['marks'])->filter(fn ($byDate) => isset($byDate[$date['date']]))->count() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('instructor.courses.attendance.import.save', $course) }}" class="d-flex gap-2">
        @csrf
        @method('PUT')
        <button type="submit" class="btn btn-accent" @disabled($markCount === 0 && $dropouts === [])><i class="bi bi-check2 me-1"></i>Save attendance</button>
        <a href="{{ route('instructor.courses.attendance', $course) }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
    <p class="small text-secondary mt-2">Saving replaces marks already taken for these students on these dates; other marks stay.</p>
@endsection
