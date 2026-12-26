@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.results', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to results</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
        $seesAll = $course->results_visible && $hiddenMarks === [];
        $confirm = 'Email this marks sheet to '.$recipient.'?'.($seesAll ? '' : ' It includes marks that students can\'t see on the site yet.');
    @endphp

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div class="me-auto">
            <h2 class="h5 mb-0">{{ $entry->name }} <span class="text-secondary fw-normal small font-monospace">{{ $entry->roll_number }}</span>@if ($entry->isDropped()) <span class="badge badge-dropped">Dropped</span>@endif</h2>
            <div class="small text-secondary">
                @if ($recipient)
                    {{ $recipient }}@if ($entry->marks_emailed_at) · last emailed <x-local-time :at="$entry->marks_emailed_at" />@endif
                @else
                    No email yet. Add it on the <a href="{{ route('instructor.courses.roster', [$course, 'edit' => $entry->id]) }}#entry-form">Roster</a> tab to send the marks.
                @endif
            </div>
        </div>
        @if ($result)
            <a href="{{ route('instructor.courses.results.student.pdf', [$course, $entry]) }}" class="btn btn-outline-accent"><i class="bi bi-file-earmark-pdf me-1"></i>Download PDF</a>
            @if ($canEdit && $recipient && ! $entry->isDropped())
                <form method="POST" action="{{ route('instructor.courses.results.student.email', [$course, $entry]) }}" data-confirm="{{ $confirm }}">
                    @csrf
                    <button type="submit" class="btn btn-accent"><i class="bi bi-envelope me-1"></i>Email to student</button>
                </form>
            @endif
        @endif
    </div>

    @if ($entry->isDropped())
        <div class="alert alert-danger">This student is marked as dropped, so their marks are read-only. Undo the drop on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> tab to change them.</div>
    @endif

    @if (! $result)
        <div class="alert alert-info">The marks sheet appears once the course has a marks scheme. Set it on the <a href="{{ route('instructor.courses.results', $course) }}">Results</a> tab.</div>
    @else
        @unless ($seesAll)
            <div class="alert alert-info small" data-hidden-note>This sheet, its PDF and the email show every mark, including those students can't see on the site yet.</div>
        @endunless
        <div class="card" data-marks-sheet>
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0 me-auto">Marks sheet</h3>
                <span class="fw-semibold">{{ $result['row']['total'] === null ? '–' : $number($result['row']['total']) }} / {{ $number($result['weight']) }}</span>
            </div>
            <ul class="list-group list-group-flush small">
                @foreach ($result['assessments'] as $part)
                    @php($cell = $result['row']['parts'][$part->id])
                    <li class="list-group-item" data-sheet-part="{{ $part->name }}">
                        <div class="d-flex gap-2">
                            <span class="me-auto"><span class="fw-semibold">{{ $part->name }}</span> <span class="text-secondary">({{ $cell['detail'] }})</span></span>
                            <span class="fw-semibold text-nowrap">{{ $cell['score'] === null ? '–' : $number($cell['score']) }} / {{ $number($part->weight) }}</span>
                        </div>
                        @if ($cell['items'] !== [])
                            <ul class="list-unstyled mt-2 mb-0 ps-3">
                                @foreach ($cell['items'] as $item)
                                    <li @class(['d-flex gap-2 py-1', 'text-secondary' => ! $item['counted']])>
                                        <span class="me-auto">{{ $item['title'] }}@unless ($item['counted']) <span class="badge bg-label-secondary fw-normal">Not counted</span>@endunless</span>
                                        <span @class(['text-end', 'text-danger' => $item['absent'] && $item['counted']])>{{ \App\Services\Course\StudentMarksSheet::itemMark($item) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
                @if ($result['sessionalWeight'] > 0)
                    <li class="list-group-item d-flex gap-2 text-secondary">
                        <span class="me-auto">Sessional (all categories)</span>
                        <span>{{ $result['row']['sessional'] === null ? '–' : $number($result['row']['sessional']) }} / {{ $number($result['sessionalWeight']) }}</span>
                    </li>
                @endif
                <li class="list-group-item d-flex gap-2">
                    <span class="me-auto">Attendance</span>
                    <span>
                        @if ($attendance['percent'] === null)
                            Not marked
                        @else
                            {{ $attendance['presents'] }} of {{ $attendance['counted'] }} classes ({{ \App\Services\Course\CourseAttendance::percentLabel($attendance['percent']) }}%)
                        @endif
                        @if ($canEdit && ! $entry->isDropped())
                            · <a href="{{ route('instructor.courses.attendance.student', [$course, $entry]) }}">Edit</a>
                        @endif
                    </span>
                </li>
            </ul>
        </div>
    @endif
@endsection
