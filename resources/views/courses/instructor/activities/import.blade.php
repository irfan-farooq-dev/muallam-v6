@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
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
        $newStudents = $sheet['newStudents'] ?? [];
    @endphp

    <h2 class="h5 mb-3">Check the marks import</h2>

    <div class="card mb-4" data-import-summary>
        <ul class="list-group list-group-flush">
            <li class="list-group-item">
                <strong>{{ $sheet['students'] }}</strong> {{ \Illuminate\Support\Str::plural('student', $sheet['students']) }} matched by roll number{{ $newStudents !== [] ? ' and '.count($newStudents).' not on the roster yet (below)' : '' }},
                <strong>{{ $markCount }}</strong> marks: {{ $all->sum('new') }} new, {{ $all->sum('changed') }} changed, {{ $markCount - $toSave }} already saved.
            </li>
            @if ($sheet['unknown'] !== [])
                <li class="list-group-item text-warning" data-import-unknown>
                    <i class="bi bi-exclamation-triangle me-1"></i><strong>Not a roll number, skipped:</strong> {{ implode(', ', $sheet['unknown']) }}.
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
                    <strong>Comments:</strong> these students count as absent (0), and the comment is kept with the absence.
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
                    <strong>A marks scheme will be added</strong>, as the course has none: Sessional 25 (Quizzes 50%, best 5 count; Labs 25%; Assignments 25%), Midterm 35, Final 40. You can change it on the Results tab.
                </li>
            @endif
        </ul>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title mb-0">What will be saved</h3>
            <div class="small mt-2 d-flex flex-wrap gap-2" data-import-legend>
                <span class="badge badge-added">New: not on the site yet</span>
                <span class="badge badge-changed">Changed: replaces marks or a total already saved</span>
            </div>
        </div>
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
                        <tr data-import-column="{{ $column['title'] }}" @class(['row-added' => $column['id'] === null, 'row-changed' => $column['id'] !== null && ($column['changed'] > 0 || $column['old_total'] !== null)])>
                            <td><span class="fw-semibold">{{ $column['title'] }}</span>@if ($column['id'] === null) <span class="badge badge-added">New activity</span>@endif</td>
                            <td>
                                @if ($column['date'])
                                    <span class="text-nowrap">{{ \Carbon\CarbonImmutable::parse($column['date'])->format('D j M Y') }}</span>
                                    <div class="text-secondary">{{ $column['class'] ? 'Class '.$column['class'] : 'No class on the schedule that day' }}</div>
                                    @if (array_key_exists('suggested_class_id', $column) && $classes->isNotEmpty())
                                        <label class="d-block mt-1">
                                            <span class="d-block text-secondary">Held in class on</span>
                                            <select name="classes[{{ $loop->index }}]" form="save-import" class="form-select form-select-sm" style="min-width: 11rem" data-choose-class>
                                                <option value="">No class (not on attendance)</option>
                                                @foreach ($classes as $class)
                                                    <option value="{{ $class->id }}" @selected($class->id === $column['suggested_class_id'])>{{ $class->held_on->format('D j M Y') }}</option>
                                                @endforeach
                                            </select>
                                        </label>
                                    @endif
                                @else
                                    <span class="text-secondary">–</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $number($column['total']) }}@if ($column['old_total'] !== null)<div class="text-warning">was {{ $number($column['old_total']) }}</div>@endif</td>
                            <td @class(['text-end', 'cell-added' => $column['new'] > 0])>{{ $column['new'] }}</td>
                            <td @class(['text-end', 'cell-changed' => $column['changed'] > 0])>{{ $column['changed'] }}</td>
                            <td class="text-end">{{ $column['absent'] }}</td>
                        </tr>
                    @endforeach
                    @foreach ($sheet['exams'] as $exam)
                        <tr data-import-column="{{ $exam['name'] }}" @class(['row-changed' => $exam['changed'] > 0 || $exam['old_total'] !== null, 'row-added' => $exam['changed'] === 0 && $exam['old_total'] === null && $exam['new'] > 0 && $exam['new'] === count($exam['cells'])])>
                            <td>
                                <span class="fw-semibold">{{ $exam['name'] }}</span> <span class="badge bg-label-primary">Exam</span>
                                @if ($exam['breakdown'] !== [])
                                    <div class="text-secondary">{{ collect($exam['breakdown'])->map(fn ($clo) => $clo['name'].' ('.$number($clo['out_of']).')')->implode(' + ') }}</div>
                                @endif
                            </td>
                            <td class="text-secondary">{{ empty($exam['date']) ? '–' : \Carbon\CarbonImmutable::parse($exam['date'])->format('D j M Y') }}</td>
                            <td class="text-end">{{ $number($exam['total']) }}@if ($exam['old_total'] !== null)<div class="text-warning">was {{ $number($exam['old_total']) }}</div>@endif</td>
                            <td @class(['text-end', 'cell-added' => $exam['new'] > 0])>{{ $exam['new'] }}</td>
                            <td @class(['text-end', 'cell-changed' => $exam['changed'] > 0])>{{ $exam['changed'] }}</td>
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
                    <li class="list-group-item py-1 row-changed">{{ $change }}</li>
                @endforeach
                @if (count($sheet['changes']) > $changesShown)
                    <li class="list-group-item py-1 text-secondary">and {{ count($sheet['changes']) - $changesShown }} more</li>
                @endif
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('instructor.courses.activities.import-marks.save', $course) }}" id="save-import">
        @csrf
        @method('PUT')
        @if ($newStudents !== [])
            <div class="card mb-4" data-import-new-students>
                <div class="card-header">
                    <h3 class="card-title mb-0">Students not on the roster ({{ count($newStudents) }})</h3>
                    <div class="small text-secondary mt-1">
                        Ticked students are added to the roster with their marks. Untick a mistyped roll number to skip that row.
                        They need no account; one who signs up with this email and joins the course is matched to their marks.
                    </div>
                </div>
                <ul class="list-group list-group-flush">
                    @foreach ($newStudents as $roll => $student)
                        <li class="list-group-item">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="add-student-{{ $loop->index }}" name="add_students[]" value="{{ $roll }}" checked>
                                <label class="form-check-label" for="add-student-{{ $loop->index }}">
                                    <span class="font-monospace small">{{ $roll }}</span> <span class="fw-semibold">{{ $student['name'] }}</span>
                                    <span class="small text-secondary">{{ $student['email'] ?? 'no email; you can add it on the Roster tab' }}</span>
                                </label>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="d-flex gap-2">
        <button type="submit" class="btn btn-accent" @disabled($toSave === 0 && ! $settingsChange)><i class="bi bi-check2 me-1"></i>Save marks</button>
        <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
    <p class="small text-secondary mt-2">New marks stay hidden from students until you click “Show to students”. Corrections to marks they already see show at once.</p>
@endsection
