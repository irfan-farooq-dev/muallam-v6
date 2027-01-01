@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.gradebook', $course) }}" class="btn btn-outline-accent"><i class="bi bi-table me-1"></i>Gradebook</a>
    @if ($canEdit)
        <a href="{{ route('instructor.courses.activities.create', $course) }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New activity</a>
    @endif
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">Assignments, labs, quizzes and vivas: set the marks and due time, then grade what your {{ $studentsCount }} {{ \Illuminate\Support\Str::plural('student', $studentsCount) }} hand in.</p>

    @if ($canEdit)
        @include('courses.instructor.partials.hidden-marks', ['from' => 'activities'])
    @endif

    @if (session('importErrors'))
        <div class="alert alert-warning small" data-import-errors>
            <div class="fw-semibold mb-1">Columns that could not be imported:</div>
            <ul class="mb-0">
                @foreach (session('importErrors') as $importError)
                    <li>{{ $importError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($hasRoster && $activities->isNotEmpty())
        <div class="card mb-3" data-marks-export>
            <div class="card-body py-3 d-flex flex-wrap align-items-center gap-2">
                <div style="flex: 1 1 16rem">
                    <div class="fw-semibold"><i class="bi bi-download me-1"></i>Download the marks sheet</div>
                    <div class="small text-secondary">Every activity and exam, one column each. An empty cell means no mark yet. You can edit the file and upload it again below.
                        For the university's CMS, use the <a href="{{ route('instructor.courses.results.cms', $course) }}">University CMS sheet</a>.</div>
                </div>
                @if (\App\Support\XlsxFile::isSupported())
                    <a href="{{ route('instructor.courses.activities.export-marks', [$course, 'xlsx']) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-file-earmark-excel me-1"></i>Excel (.xlsx)</a>
                @endif
                <a href="{{ route('instructor.courses.activities.export-marks', [$course, 'csv']) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
            </div>
        </div>
    @endif

    @if ($hasRoster && $canEdit)
        <details class="card mb-4" data-marks-import @if ($errors->getBag('marksImport')->any()) open @endif>
            <summary class="card-header"><span class="h6"><i class="bi bi-upload me-1"></i>Import marks from a spreadsheet</span></summary>
            <div class="card-body">
                <form method="POST" action="{{ route('instructor.courses.activities.import-marks.read', $course) }}" enctype="multipart/form-data">
                    @csrf
                    <p class="small text-secondary mb-2">
                        Your marks sheet as an Excel (.xlsx) or CSV file, with a <strong>Roll No.</strong> column and one column per quiz, lab, assignment or exam.
                        Put the total marks and the date in the heading:
                    </p>
                    <ul class="small text-secondary">
                        <li><code>Quiz 1 (T.M: 10) - Date: 17-09-2026</code>, <code>Lab 1 (T.M: 10) - Date: 24-09-2026</code></li>
                        <li><code>Midterm CLO 1 (30)</code>, <code>Midterm CLO 2 (10)</code> or <code>Final (T.M: 40)</code> for exams</li>
                    </ul>
                    <p class="small text-secondary">
                        “Absent” in a cell counts as 0. Any other words, such as SSI Visit, Leave or Ill, count as absent too and are kept as a comment.
                        Students who aren't on the roster can be added in the next step. You check everything before it is saved,
                        and you can upload the corrected sheet again at any time.
                    </p>
                    <input type="file" name="file" accept=".xlsx,.csv,text/csv,text/plain" required aria-label="Marks sheet, Excel or CSV"
                           @class(['form-control', 'is-invalid' => $errors->getBag('marksImport')->has('file')])>
                    <div class="field-error">{{ $errors->getBag('marksImport')->first('file') }}</div>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="empty_is_absent" name="empty_is_absent" value="1" checked>
                        <label class="form-check-label" for="empty_is_absent">Count empty cells as absent (marks already on the site stay)</label>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" id="create_missing" name="create_missing" value="1" checked>
                        <label class="form-check-label" for="create_missing">Add activities that aren't on the site yet (students aren't notified)</label>
                    </div>
                    <button type="submit" class="btn btn-accent mt-3">Check the sheet<i class="bi bi-arrow-right ms-1"></i></button>
                </form>
            </div>
        </details>
    @endif

    <div class="card">
        @if ($activities->isEmpty())
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-clipboard-check display-6 d-block mb-3"></i>
                No activities yet.
                @if ($canEdit)
                    <div class="mt-3"><a href="{{ route('instructor.courses.activities.create', $course) }}" class="btn btn-accent">Set the first activity</a></div>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            @if ($canEdit)<th style="width: 90px;">Order</th>@endif
                            <th>Activity</th>
                            <th>Due</th>
                            <th class="text-end">Marks</th>
                            <th>Handed in</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($activities as $activity)
                            @php
                                $isJustAdded = in_array($activity->id, session('importedActivities.new', []), true);
                                $isJustChanged = in_array($activity->id, session('importedActivities.changed', []), true);
                            @endphp
                            <tr @class(['row-added' => $isJustAdded, 'row-changed' => $isJustChanged])>
                                @if ($canEdit)
                                    <td class="text-nowrap">
                                        @foreach (['up' => 'bi-chevron-up', 'down' => 'bi-chevron-down'] as $direction => $icon)
                                            <form method="POST" action="{{ route('instructor.courses.activities.move', [$course, $activity]) }}" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="direction" value="{{ $direction }}">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary"
                                                        @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))
                                                        aria-label="Move {{ $activity->title }} {{ $direction }}"><i class="bi {{ $icon }}"></i></button>
                                            </form>
                                        @endforeach
                                    </td>
                                @endif
                                <td style="min-width: 220px;">
                                    <span class="badge bg-label-primary me-1">{{ $activity->activity_type }}</span>
                                    @unless ($activity->is_published)
                                        <span class="badge bg-label-secondary me-1">Hidden</span>
                                    @endunless
                                    @if ($isJustAdded)
                                        <span class="badge badge-added me-1">New from the sheet</span>
                                    @elseif ($isJustChanged)
                                        <span class="badge badge-changed me-1">Changed by the sheet</span>
                                    @endif
                                    @if ($activity->marks_hidden)
                                        <span class="badge bg-label-warning me-1">Marks not shown</span>
                                    @endif
                                    <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}" class="fw-semibold">{{ $activity->title }}</a>
                                    @if ($activity->section)
                                        <div class="small text-secondary">{{ $activity->section->title }}</div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">
                                    @if ($activity->due_at)
                                        <x-local-time :at="$activity->due_at" />
                                        @if ($activity->isPastDue())
                                            <div class="text-secondary">{{ $activity->allow_late ? 'Late work allowed' : 'Closed' }}</div>
                                        @endif
                                    @else
                                        <span class="text-secondary">No due time</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $activity->total_marks, 2), '0'), '.') }}</td>
                                <td class="small">
                                    @if ($activity->requires_submission)
                                        {{ $activity->submissions_count }} / {{ $studentsCount }}
                                        <span class="text-secondary">&middot; {{ $activity->graded_count }} graded</span>
                                    @else
                                        <span class="text-secondary">{{ $activity->submission_link ? 'Handed in through a link' : 'Nothing to hand in online' }} &middot; {{ $activity->graded_count }} graded</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if ($hasRoster && $canEdit)
                                        <a href="{{ route('instructor.courses.activities.marks', [$course, $activity]) }}" class="btn btn-sm btn-accent" title="Enter marks for the class"><i class="bi bi-grid-3x3-gap me-1"></i>Marks</a>
                                        <a href="{{ route('instructor.courses.activities.samples', [$course, $activity]) }}" class="btn btn-sm btn-outline-accent" title="Sample papers: highest, average, lowest" aria-label="Sample papers of {{ $activity->title }}"><i class="bi bi-images"></i></a>
                                    @endif
                                    <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}" class="btn btn-sm btn-outline-accent" title="{{ $activity->requires_submission ? 'See handed-in work and grade it' : 'Grade' }}"><i class="bi bi-check2-square"></i></a>
                                    @if ($canEdit)
                                        <a href="{{ route('instructor.courses.activities.edit', [$course, $activity]) }}" class="btn btn-sm btn-outline-accent" aria-label="Edit {{ $activity->title }}"><i class="bi bi-pencil"></i></a>
                                        <form method="POST" action="{{ route('instructor.courses.activities.destroy', [$course, $activity]) }}" class="d-inline"
                                              data-confirm="{{ 'Delete "'.$activity->title.'" and everything students handed in for it?' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $activity->title }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
