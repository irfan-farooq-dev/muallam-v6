@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php($conducted = $sheet['classes'])

    <p class="text-secondary mb-4">
        Take attendance for each class from the roster: P (present), A (absent) or L (leave, counts as absent). Dropped
        students need no attendance and show dashes. A class counts as conducted once its attendance is taken; each
        student's % is their presents out of the conducted classes they were marked for.
    </p>

    @unless ($hasRoster)
        <div class="alert alert-info">
            Add your students on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> tab first; attendance is taken from that list.
        </div>
    @endunless

    @if ($hasRoster && $unmatchedCount > 0)
        <div class="alert alert-warning" data-unmatched-students>
            {{ trans_choice('{1} 1 student who joined is|[2,*] :count students who joined are', $unmatchedCount) }} not matched to a roll number, so they can't see their attendance.
            <a href="{{ route('instructor.courses.roster', $course) }}">Match them on the Roster tab</a>.
        </div>
    @endif

    @if ($hasRoster && $canEdit)
        <details class="card mb-4" data-attendance-import @if ($errors->getBag('attendanceImport')->any()) open @endif>
            <summary class="card-header"><span class="h6"><i class="bi bi-upload me-1"></i>Import attendance from a spreadsheet</span></summary>
            <div class="card-body">
                <form method="POST" action="{{ route('instructor.courses.attendance.import.read', $course) }}" enctype="multipart/form-data">
                    @csrf
                    <p class="small text-secondary">
                        The university's sheet saved as CSV: <strong>Roll No.</strong>, Name, one column per class date (e.g. 08/09/2026) with
                        P, A, L or NA, then No. of Presents and % (ignored; worked out again). You see what will be saved before anything changes.
                        A date with no class on the schedule gets a new class. A student with NA on 2 or more dates is marked as dropped.
                    </p>
                    <input type="file" name="file" accept=".csv,text/csv,text/plain" required aria-label="Attendance CSV file"
                           @class(['form-control', 'is-invalid' => $errors->getBag('attendanceImport')->has('file')])>
                    <div class="field-error">{{ $errors->getBag('attendanceImport')->first('file') }}</div>
                    <button type="submit" class="btn btn-accent mt-3">Read the file</button>
                </form>
            </div>
        </details>

        <div class="card mb-4" data-attendance-classes>
            <div class="card-header"><h3 class="card-title mb-0">Take attendance</h3></div>
            @if ($classes->isEmpty())
                <div class="card-body text-secondary">
                    No classes so far. Classes come from the <a href="{{ route('instructor.courses.schedule', $course) }}">Schedule</a>; attendance opens on the day of each class.
                </div>
            @else
                <ul class="list-group list-group-flush" style="max-height: 22rem; overflow-y: auto;">
                    @foreach ($classes as $class)
                        <li class="list-group-item d-flex flex-wrap align-items-center gap-2" data-class="{{ $class->id }}">
                            <span class="me-auto">
                                <span class="fw-semibold">{{ $class->held_on->format('D j M Y') }}</span>
                                <span class="text-secondary small">{{ $class->timeLabel() }}</span>
                            </span>
                            @if ($class->attendances_count > 0)
                                <span class="badge bg-label-success"><i class="bi bi-check2 me-1"></i>Taken</span>
                                <a href="{{ route('instructor.courses.attendance.take', [$course, $class]) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            @else
                                <a href="{{ route('instructor.courses.attendance.take', [$course, $class]) }}" class="btn btn-sm btn-accent">Take attendance</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <div class="card" data-attendance-sheet>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Attendance sheet</h3>
            <span class="small text-secondary">{{ $conducted->count() }} of {{ $sheet['planned'] }} classes conducted</span>
            @if ($sheet['rows'] !== [])
                <a href="{{ route('instructor.courses.attendance.export', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-download me-1"></i>Download CSV</a>
            @endif
        </div>
        @if ($sheet['rows'] === [])
            <div class="card-body text-secondary">No students on the roster yet.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-striped table-hover attendance-sheet align-middle mb-0 small text-nowrap" data-sheet-tooltips>
                    <thead>
                        <tr>
                            <th scope="col">Sr.</th>
                            <th scope="col">Roll No</th>
                            <th scope="col">Name</th>
                            @foreach ($conducted as $class)
                                @php($classActivities = $sheet['activities'][$class->id] ?? [])
                                <th scope="col" @class(['text-center', 'has-activity' => $classActivities !== []])
                                    data-tip="{{ $class->held_on->format('l j F Y') }}{{ $classActivities === [] ? '' : ' · '.collect($classActivities)->map(fn ($activity) => $activity->activity_type.': '.$activity->title.($activity->is_published ? '' : ' (draft)'))->implode(' · ') }}">
                                    {{ $class->held_on->format('d/m') }}
                                    @if ($classActivities !== [])
                                        <span class="d-block">
                                            @foreach ($classActivities as $activity)
                                                <i class="bi {{ $activity->typeIcon() }}" aria-hidden="true"></i><span class="visually-hidden">{{ $activity->activity_type }}</span>
                                            @endforeach
                                        </span>
                                    @endif
                                </th>
                            @endforeach
                            <th scope="col" class="text-center">Presents</th>
                            <th scope="col" class="text-center">Absences</th>
                            <th scope="col" class="text-center">%</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sheet['rows'] as $row)
                            @php($dropped = $row['entry']->isDropped())
                            @php($student = $row['entry']->name.' · '.$row['entry']->roll_number)
                            <tr @class(['row-dropped' => $dropped, \App\Services\Course\CourseAttendance::absencesLevel($row)]) data-sheet-row="{{ $row['entry']->roll_number }}">
                                <td data-tip="{{ $student }}">{{ $loop->iteration }}</td>
                                <td class="font-monospace" data-tip="{{ $student }}">{{ $row['entry']->roll_number }}</td>
                                <td data-tip="{{ $student }}">
                                    @if ($canEdit && ! $dropped)
                                        <a href="{{ route('instructor.courses.attendance.student', [$course, $row['entry']]) }}">{{ $row['entry']->name }}</a>
                                    @else
                                        {{ $row['entry']->name }}
                                    @endif
                                    @if ($dropped)
                                        <span class="badge badge-dropped ms-1">Dropped</span>
                                    @endif
                                </td>
                                @foreach ($conducted as $class)
                                    @php($mark = $row['marks'][$class->id] ?? null)
                                    <td @class(['text-center', 'text-'.($mark?->tone() ?? 'secondary'), 'has-activity' => isset($sheet['activities'][$class->id])])
                                        data-tip="{{ $student }} · {{ $class->held_on->format('D j M') }}{{ $mark ? ': '.$mark->label() : '' }}">{{ $mark?->code() ?? '–' }}</td>
                                @endforeach
                                <td class="text-center" data-tip="{{ $student }}">{{ $dropped ? '–' : $row['presents'] }}</td>
                                <td class="text-center" data-tip="{{ $student }}" data-absences>{{ $dropped ? '–' : $row['absences'] }}</td>
                                <td @class(['text-center fw-semibold', 'text-danger' => $row['percent'] !== null && $row['percent'] < 75]) data-tip="{{ $student }}">
                                    {{ $row['percent'] === null ? '–' : \App\Services\Course\CourseAttendance::percentLabel($row['percent']) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-secondary pt-2 d-flex flex-wrap gap-3">
                @if ($canEdit)
                    <span>Click a name to mark all of that student's classes on one page.</span>
                @endif
                <span>% is out of all {{ $sheet['classes']->count() }} classes conducted; a class shown as – counts too, so fill those in for students added late.</span>
                <span>Below 75% is shown in red.</span>
                @include('courses.partials.activity-key', ['activitiesByClass' => $sheet['activities']])
                <span><span class="attendance-key absences-warning me-1"></span>{{ \App\Services\Course\CourseAttendance::ABSENCES_WARNING }}–{{ \App\Services\Course\CourseAttendance::ABSENCES_HIGH - 1 }} absences</span>
                <span><span class="attendance-key absences-high me-1"></span>{{ \App\Services\Course\CourseAttendance::ABSENCES_HIGH }} or more absences</span>
            </div>
        @endif
    </div>
@endsection

@include('courses.partials.attendance-tooltips')
