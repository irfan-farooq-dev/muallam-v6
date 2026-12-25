@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $total = \App\Models\Course\CourseAssessment::number((float) $activity->total_marks);
    @endphp

    <h2 class="h5 mb-1">{{ $activity->title }} <span class="text-secondary fw-normal small">{{ $activity->activity_type }} · out of {{ $total }}</span></h2>
    <p class="text-secondary small mb-3">
        Type each student's marks and save. Leave a box empty for no marks yet (work they handed in stays, waiting to be graded).
        Tick <strong>Absent</strong> for a student who missed it (counts as 0); a comment such as Leave, Ill or SSI Visit is optional.
        Students without an account get marks too; they see them once they join with their roster email.
    </p>

    @if ($activity->marks_hidden)
        <div class="alert alert-info small">Students can't see these marks yet. Show them from the <a href="{{ route('instructor.courses.activities.index', $course) }}">Activities</a> page.</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger small">Some marks need fixing: {{ $errors->first() }}</div>
    @endif

    @if ($entries->isEmpty())
        <div class="alert alert-info">Add your students on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> tab first.</div>
    @else
        <form method="POST" action="{{ route('instructor.courses.activities.marks.update', [$course, $activity]) }}">
            @csrf
            @method('PUT')
            <div class="card" data-marks-grid>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Sr.</th>
                                <th scope="col">Roll No</th>
                                <th scope="col">Name</th>
                                <th scope="col">Hand-in</th>
                                <th scope="col">Absent</th>
                                <th scope="col" class="text-end">Marks / {{ $total }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                @php
                                    $submission = $submissions[$entry->id] ?? null;
                                    $isAbsent = $errors->any() ? old('absent.'.$entry->id) !== null : (bool) $submission?->is_absent;
                                    $value = old('marks.'.$entry->id, $submission?->obtained_marks !== null && ! $submission->is_absent ? \App\Models\Course\CourseAssessment::number((float) $submission->obtained_marks) : '');
                                @endphp
                                <tr @class(['row-dropped' => $entry->isDropped()]) x-data data-marks-row="{{ $entry->roll_number }}">
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="font-monospace small">{{ $entry->roll_number }}</td>
                                    <td>{{ $entry->name }}@if ($entry->isDropped()) <span class="badge badge-dropped">Dropped</span>@endif</td>
                                    <td class="small">
                                        @if ($submission?->submitted_at)
                                            <a href="{{ route('instructor.courses.activities.submissions', [$course, $activity]) }}#submission-{{ $submission->id }}">
                                                Handed in{{ $submission->status === \App\Enums\Course\SubmissionStatus::Late ? ' (late)' : '' }}
                                            </a>
                                        @else
                                            <span class="text-secondary">–</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="checkbox" class="form-check-input mt-0" name="absent[{{ $entry->id }}]" value="1" aria-label="{{ $entry->name }} was absent" @disabled($entry->isDropped()) @checked($isAbsent) x-ref="absent">
                                            <input type="text" name="notes[{{ $entry->id }}]" value="{{ old('notes.'.$entry->id, $submission?->absence_note) }}" maxlength="255" aria-label="Why {{ $entry->name }} was absent" @disabled($entry->isDropped())
                                                   class="form-control form-control-sm" style="min-width: 8rem" placeholder="Comment" @input="if ($event.target.value.trim()) $refs.absent.checked = true">
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <label class="visually-hidden" for="mark-{{ $entry->id }}">Marks of {{ $entry->name }}</label>
                                        <input type="number" id="mark-{{ $entry->id }}" name="marks[{{ $entry->id }}]" value="{{ $value }}" step="0.01" min="0" @disabled($entry->isDropped()) max="{{ (float) $activity->total_marks }}"
                                               @class(['form-control form-control-sm d-inline-block text-end', 'is-invalid' => $errors->has('marks.'.$entry->id)]) style="width: 7rem">
                                        @error('marks.'.$entry->id)
                                            <div class="field-error">{{ $message }}</div>
                                        @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body d-flex gap-2">
                    <button type="submit" class="btn btn-accent"><i class="bi bi-check2 me-1"></i>Save marks</button>
                    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-outline-secondary">Back to activities</a>
                </div>
            </div>
        </form>
    @endif
@endsection
