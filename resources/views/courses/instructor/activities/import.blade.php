@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-arrow-left me-1"></i>Activities</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
        $all = collect($sheet['activities'])->concat($sheet['exams']);
        $markCount = $all->sum(fn ($column) => count($column['cells']));
        $toSave = $all->sum(fn ($column) => $column['new'] + $column['changed']);
        $settingsChange = $all->contains(fn ($column) => $column['old_total'] !== null || ! empty($column['date']) || $column['id'] === null);
        $changesShown = 60;
    @endphp

    <h2 class="h5 mb-3">Check the marks import</h2>

    <div class="card mb-4" data-import-summary>
        <ul class="list-group list-group-flush">
            <li class="list-group-item">
                <strong>{{ $sheet['students'] }}</strong> {{ \Illuminate\Support\Str::plural('student', $sheet['students']) }} matched by roll number,
                <strong>{{ $markCount }}</strong> marks: {{ $all->sum('new') }} new, {{ $all->sum('changed') }} changed, {{ $markCount - $toSave }} already saved.
            </li>
            @if ($sheet['unknown'] !== [])
                <li class="list-group-item text-warning" data-import-unknown>
                    <i class="bi bi-exclamation-triangle me-1"></i><strong>Not on the roster, skipped:</strong> {{ implode(', ', $sheet['unknown']) }}.
                    Add them on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a>, then upload the sheet again.
                </li>
            @endif
            @if ($sheet['unclear'] !== [])
                <li class="list-group-item text-warning" data-import-unclear>
                    <i class="bi bi-exclamation-triangle me-1"></i><strong>Could not be read, skipped:</strong> {{ implode('; ', array_slice($sheet['unclear'], 0, 20)) }}{{ count($sheet['unclear']) > 20 ? '…' : '.' }}
                </li>
            @endif
            @if ($sheet['empty'] !== [])
                <li class="list-group-item" data-import-empty>
                    <strong>Empty cells that will count as absent (0).</strong> If a paper isn't marked yet, fill it in and upload again.
                    <ul class="small mb-0 mt-1">
                        @foreach ($sheet['empty'] as $title => $rolls)
                            <li><span class="fw-semibold">{{ $title }}</span> ({{ count($rolls) }}): {{ implode(', ', $rolls) }}</li>
                        @endforeach
                    </ul>
                </li>
            @endif
            @if ($sheet['words'] !== [])
                <li class="list-group-item" data-import-words>
                    <strong>Words that will count as absent (0):</strong>
                    @foreach ($sheet['words'] as $word => $cells)
                        “{{ $word }}”: {{ implode(', ', $cells) }}{{ $loop->last ? '.' : ';' }}
                    @endforeach
                </li>
            @endif
            @if ($sheet['noMarks'] !== [])
                <li class="list-group-item" data-import-no-marks>
                    <strong>No marks in any activity:</strong> {{ implode(', ', $sheet['noMarks']) }}.
                    If they left the course, drop them on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> first; otherwise they get 0.
                </li>
            @endif
            @if ($sheet['dropped'] !== [])
                <li class="list-group-item text-secondary" data-import-dropped>Dropped students, skipped: {{ implode(', ', $sheet['dropped']) }}.</li>
            @endif
            @if ($sheet['missing'] !== [])
                <li class="list-group-item text-secondary" data-import-missing>On the roster but not in the sheet, nothing changes: {{ implode(', ', $sheet['missing']) }}.</li>
            @endif
            @if ($sheet['skipped'] !== [])
                <li class="list-group-item text-secondary" data-import-skipped>
                    Columns and notes:
                    <ul class="small mb-0 mt-1">
                        @foreach ($sheet['skipped'] as $note)
                            <li>{{ $note }}</li>
                        @endforeach
                    </ul>
                </li>
            @endif
            @if ($sheet['addsScheme'])
                <li class="list-group-item" data-import-scheme>
                    <strong>A marks scheme will be added</strong>, as the course has none: Quizzes 12.5 (best 5 count), Labs and assignments 12.5, Midterm 35, Final 40. You can change it on the Results tab.
                </li>
            @endif
        </ul>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title mb-0">What will be saved</h3></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 small">
                <thead>
                    <tr>
                        <th scope="col">Column</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="text-end">Out of</th>
                        <th scope="col" class="text-end">New</th>
                        <th scope="col" class="text-end">Changed</th>
                        <th scope="col" class="text-end">Absent</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sheet['activities'] as $column)
                        <tr data-import-column="{{ $column['title'] }}">
                            <td><span class="fw-semibold">{{ $column['title'] }}</span>@if ($column['id'] === null) <span class="badge bg-label-info">New activity</span>@endif</td>
                            <td>
                                @if ($column['date'])
                                    <span class="text-nowrap">{{ \Carbon\CarbonImmutable::parse($column['date'])->format('D j M Y') }}</span>
                                    <div class="text-secondary">{{ $column['class'] ? 'Class '.$column['class'] : 'No class on the schedule that day' }}</div>
                                @else
                                    <span class="text-secondary">–</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $number($column['total']) }}@if ($column['old_total'] !== null)<div class="text-warning">was {{ $number($column['old_total']) }}</div>@endif</td>
                            <td class="text-end">{{ $column['new'] }}</td>
                            <td class="text-end">{{ $column['changed'] }}</td>
                            <td class="text-end">{{ $column['absent'] }}</td>
                        </tr>
                    @endforeach
                    @foreach ($sheet['exams'] as $exam)
                        <tr data-import-column="{{ $exam['name'] }}">
                            <td>
                                <span class="fw-semibold">{{ $exam['name'] }}</span> <span class="badge bg-label-primary">Exam</span>
                                @if ($exam['breakdown'] !== [])
                                    <div class="text-secondary">{{ collect($exam['breakdown'])->map(fn ($clo) => $clo['name'].' ('.$number($clo['out_of']).')')->implode(' + ') }}</div>
                                @endif
                            </td>
                            <td class="text-secondary">–</td>
                            <td class="text-end">{{ $number($exam['total']) }}@if ($exam['old_total'] !== null)<div class="text-warning">was {{ $number($exam['old_total']) }}</div>@endif</td>
                            <td class="text-end">{{ $exam['new'] }}</td>
                            <td class="text-end">{{ $exam['changed'] }}</td>
                            <td class="text-end">{{ $exam['absent'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if ($sheet['changes'] !== [])
        <div class="card mb-4" data-import-changes>
            <div class="card-header"><h3 class="card-title mb-0">Marks that will change</h3></div>
            <ul class="list-group list-group-flush small">
                @foreach (array_slice($sheet['changes'], 0, $changesShown) as $change)
                    <li class="list-group-item py-1">{{ $change }}</li>
                @endforeach
                @if (count($sheet['changes']) > $changesShown)
                    <li class="list-group-item py-1 text-secondary">and {{ count($sheet['changes']) - $changesShown }} more</li>
                @endif
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('instructor.courses.activities.import-marks.save', $course) }}" class="d-flex gap-2">
        @csrf
        @method('PUT')
        <button type="submit" class="btn btn-accent" @disabled($toSave === 0 && ! $settingsChange)><i class="bi bi-check2 me-1"></i>Save marks</button>
        <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
    <p class="small text-secondary mt-2">New marks stay hidden from students until you click “Show to students”. Corrections to marks they already see show at once.</p>
@endsection
