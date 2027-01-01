@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.results', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to results</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
    @endphp

    <h2 class="h5 mb-1">University CMS sheet</h2>
    <p class="text-secondary mb-4">
        Your marks in the columns of the university's CMS. In a part where only the best count, each student's own best ones fill the columns,
        scaled to the same total, so the CMS works out the same sessional marks as Muallam.
    </p>

    @if (count($sheet['groups']) > 1)
        <form method="GET" action="{{ route('instructor.courses.results.cms', $course) }}" class="card mb-4" data-cms-groups>
            @foreach ($choices['layout'] as $id => $value)
                <input type="hidden" name="layout[{{ $id }}]" value="{{ $value }}">
                <input type="hidden" name="out_of[{{ $id }}]" value="{{ $choices['out_of'][$id] }}">
            @endforeach
            <div class="card-body">
                <div class="fw-semibold mb-1">Students to leave out</div>
                <p class="small text-secondary mb-2">Tick the roll numbers that are not in the CMS's sheet for this class.</p>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    @foreach ($sheet['groups'] as $group => $info)
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="leave_out[]" value="{{ $group }}" id="leave-out-{{ $loop->index }}" @checked(! $info['included'])>
                            <label class="form-check-label" for="leave-out-{{ $loop->index }}">{{ $group === '' ? 'Numbers only' : $group.'…' }} <span class="text-secondary">({{ $info['count'] }})</span></label>
                        </div>
                    @endforeach
                    <button type="submit" class="btn btn-sm btn-outline-accent">Update the sheet</button>
                </div>
            </div>
        </form>
    @endif

    @if ($sheet['rows'] === [] && $sheet['groups'] !== [])
        <div class="alert alert-info">Every student is left out.</div>
    @elseif ($sheet['rows'] === [] || $sheet['columns'] === [])
        <div class="alert alert-info">The sheet appears once there is a <a href="{{ route('instructor.courses.results', $course) }}">marks scheme</a>, students on the roster and some marks.</div>
    @else
        @if ($sheet['parts'] !== [])
            <form method="GET" action="{{ route('instructor.courses.results.cms', $course) }}" class="card mb-4" data-cms-layout>
                @foreach ($choices['leave_out'] as $group)
                    <input type="hidden" name="leave_out[]" value="{{ $group }}">
                @endforeach
                <div class="card-header"><h3 class="card-title mb-0">Sessional columns</h3></div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr><th scope="col">Part</th><th scope="col">Columns</th><th scope="col">Each out of</th><th scope="col">Enter in the CMS</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($sheet['parts'] as $layout)
                                @php
                                    $id = $layout['part']->id;
                                @endphp
                                <tr data-cms-part="{{ $layout['part']->name }}">
                                    <td class="fw-semibold">{{ $layout['part']->name }}</td>
                                    <td>
                                        @if ($layout['canSeparate'])
                                            <select name="layout[{{ $id }}]" class="form-select form-select-sm" style="min-width: 13.5rem" aria-label="Columns for {{ $layout['part']->name }}">
                                                <option value="separate" @selected($layout['separate'])>One per item{{ $layout['part']->count_best ? ' (best '.$layout['part']->count_best.')' : '' }}</option>
                                                <option value="together" @selected(! $layout['separate'])>All in one column</option>
                                            </select>
                                        @else
                                            <span class="small text-secondary">One column</span>
                                        @endif
                                    </td>
                                    <td><input type="number" name="out_of[{{ $id }}]" value="{{ $number($layout['outOf']) }}" min="0.01" max="{{ \App\Services\Course\UniversityMarksSheet::OUT_OF_MAX }}" step="0.01" required
                                               class="form-control form-control-sm" style="width: 6rem" aria-label="Total of each {{ $layout['part']->name }} column"></td>
                                    <td class="small text-nowrap">{{ $layout['count'] }} &times; total {{ $number($layout['outOf']) }}, normalized {{ $number($layout['part']->weight / $layout['count']) }}{{ $layout['count'] > 1 ? ' each' : '' }} = {{ $number($layout['part']->weight) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body border-top py-3"><button type="submit" class="btn btn-sm btn-outline-accent">Update the sheet</button></div>
            </form>
        @endif

        @if ($sheet['missing'] > 0)
            <div class="alert alert-warning" data-cms-missing><i class="bi bi-exclamation-triangle me-1"></i>{{ trans_choice('{1} 1 mark is missing|[2,*] :count marks are missing', $sheet['missing']) }} (shown as –). In the file those cells are empty; hover one to see why.</div>
        @endif

        <div class="card" data-cms-sheet>
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0 me-auto">{{ trans_choice('{1} 1 student|[2,*] :count students', count($sheet['rows'])) }}</h3>
                @if (\App\Support\XlsxFile::isSupported())
                    <a href="{{ route('instructor.courses.results.cms.download', [$course, 'xlsx'] + $choices) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-file-earmark-excel me-1"></i>Excel (.xlsx)</a>
                @endif
                <a href="{{ route('instructor.courses.results.cms.download', [$course, 'csv'] + $choices) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-filetype-csv me-1"></i>CSV</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 small text-nowrap">
                    <thead>
                        <tr>
                            <th scope="col">Roll No.</th>
                            <th scope="col">Name</th>
                            @foreach ($sheet['columns'] as $column)
                                <th scope="col" class="text-center">{{ $column['heading'] }}<div class="fw-normal text-secondary">= {{ $number($column['worth']) }}</div></th>
                            @endforeach
                            @if ($sheet['parts'] !== [])
                                <th scope="col" class="text-center">Sessional<div class="fw-normal text-secondary">of {{ $number($sheet['sessionalWeight']) }}, not in the file</div></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sheet['rows'] as $row)
                            <tr data-cms-row="{{ $row['roll'] }}">
                                <td class="font-monospace">{{ $row['roll'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                @foreach ($row['cells'] as $cell)
                                    <td @class(['text-center', 'text-warning' => $cell['value'] === null]) title="{{ $cell['source'] }}">{{ $cell['value'] === null ? '–' : $number($cell['value']) }}</td>
                                @endforeach
                                @if ($sheet['parts'] !== [])
                                    <td class="text-center fw-semibold">{{ $row['sessional'] === null ? '–' : $number($row['sessional']) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-secondary pt-2">
                Hover a mark to see where it comes from. An absence is 0. Dropped students are left out. An exam shows once it has marks.
            </div>
        </div>
    @endif
@endsection
