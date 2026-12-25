@extends('layouts.member')

@section('title', 'Gradebook')

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
@endsection

@section('member_content')
    @php
        $droppedIds = $course->droppedUserIds();
        $format = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    @endphp

    <p class="text-secondary mb-4">{{ $course->title }}: marks of every enrolled student in every published activity. A dash means not graded yet.</p>

    <div class="card">
        @if ($students->isEmpty() || $activities->isEmpty())
            <div class="card-body text-secondary">{{ $students->isEmpty() ? 'No students enrolled yet.' : 'No published activities yet.' }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 gradebook">
                    <thead>
                        <tr>
                            <th>Student</th>
                            @foreach ($activities as $activity)
                                <th class="text-center" title="{{ $activity->title }}">
                                    <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}">{{ \Illuminate\Support\Str::limit($activity->title, 18) }}</a>
                                    <div class="fw-normal text-secondary">/ {{ $format($activity->total_marks) }}</div>
                                </th>
                            @endforeach
                            <th class="text-end">Total <div class="fw-normal text-secondary">/ {{ $format($totalMarks) }}</div></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($students as $student)
                            @php
                                $byActivity = ($marks->get($student->id) ?? collect())->keyBy('course_activity_id');
                                $sum = $byActivity->where('status', \App\Enums\Course\SubmissionStatus::Graded)->sum(fn ($submission) => (float) $submission->obtained_marks);
                            @endphp
                            <tr @class(['row-dropped' => in_array($student->id, $droppedIds, true)])>
                                <td class="text-nowrap">{{ $student->name }}@if (in_array($student->id, $droppedIds, true)) <span class="badge badge-dropped">Dropped</span>@endif</td>
                                @foreach ($activities as $activity)
                                    @php($submission = $byActivity->get($activity->id))
                                    <td class="text-center">
                                        @if ($submission?->status === \App\Enums\Course\SubmissionStatus::Graded)
                                            @if ($submission->is_absent)
                                                <span class="text-danger" title="Absent{{ $submission->absence_note ? ': '.$submission->absence_note : '' }}">A</span>
                                            @else
                                                {{ $format($submission->obtained_marks) }}
                                            @endif
                                        @elseif ($submission)
                                            <span class="badge bg-label-info" title="{{ $submission->status->label() }}">{{ $submission->status === \App\Enums\Course\SubmissionStatus::Resubmit ? 'redo' : 'to grade' }}</span>
                                        @else
                                            <span class="text-secondary">–</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="text-end fw-semibold text-nowrap">
                                    {{ $format($sum) }}
                                    @if ($totalMarks > 0)
                                        <span class="text-secondary fw-normal small">({{ round($sum / $totalMarks * 100) }}%)</span>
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
