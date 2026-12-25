@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.results', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to results</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $outOf = \App\Models\Course\CourseAssessment::number((float) $exam->out_of);
    @endphp

    <h2 class="h5 mb-1">{{ $exam->name }} marks</h2>
    <p class="text-secondary small mb-3">Out of {{ $outOf }}, scaled to {{ \App\Models\Course\CourseAssessment::number((float) $exam->weight) }}. Leave a box empty for a student with no marks yet; tick Absent for one who missed it (counts as 0), with a comment if you like, such as Leave or Ill.</p>

    @if ($errors->any())
        <div class="alert alert-danger small">Some marks need fixing: {{ $errors->first() }}</div>
    @endif

    @if ($entries->isEmpty())
        <div class="alert alert-info">Add your students on the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a> tab first.</div>
    @else
        <form method="POST" action="{{ route('instructor.courses.results.exam.record', [$course, $exam]) }}">
            @csrf
            @method('PUT')
            <div class="card" data-exam-marks>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">Sr.</th>
                                <th scope="col">Roll No</th>
                                <th scope="col">Name</th>
                                <th scope="col">Absent</th>
                                @forelse ($exam->breakdown ?? [] as $clo)
                                    <th scope="col" class="text-end">{{ $clo['name'] }} / {{ \App\Models\Course\CourseAssessment::number((float) $clo['out_of']) }}</th>
                                @empty
                                    <th scope="col" class="text-end">Marks / {{ $outOf }}</th>
                                @endforelse
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                @php
                                    $mark = $marks->get($entry->id);
                                    $isAbsent = $errors->any() ? old('absent.'.$entry->id) !== null : (bool) $mark?->is_absent;
                                    $format = fn ($value) => $value === null || $isAbsent ? '' : \App\Models\Course\CourseAssessment::number((float) $value);
                                @endphp
                                <tr @class(['row-dropped' => $entry->isDropped()]) x-data data-exam-row="{{ $entry->roll_number }}">
                                    <td>{{ $loop->iteration }}</td>
                                    <td class="font-monospace small">{{ $entry->roll_number }}</td>
                                    <td>{{ $entry->name }}@if ($entry->isDropped()) <span class="badge badge-dropped">Dropped</span>@endif</td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="checkbox" class="form-check-input mt-0" name="absent[{{ $entry->id }}]" value="1" aria-label="{{ $entry->name }} was absent" @disabled($entry->isDropped()) @checked($isAbsent) x-ref="absent">
                                            <input type="text" name="notes[{{ $entry->id }}]" value="{{ old('notes.'.$entry->id, $mark?->absence_note) }}" maxlength="255" aria-label="Why {{ $entry->name }} was absent" @disabled($entry->isDropped())
                                                   class="form-control form-control-sm" style="min-width: 8rem" placeholder="Comment" @input="if ($event.target.value.trim()) $refs.absent.checked = true">
                                        </div>
                                    </td>
                                    @if ($exam->breakdown)
                                        @foreach ($exam->breakdown as $index => $clo)
                                            <td class="text-end">
                                                <input type="number" name="clo[{{ $entry->id }}][{{ $index }}]" value="{{ old('clo.'.$entry->id.'.'.$index, $format($mark?->breakdown[$clo['name']] ?? null)) }}" step="0.01" min="0" @disabled($entry->isDropped()) max="{{ (float) $clo['out_of'] }}"
                                                       aria-label="{{ $clo['name'] }} marks of {{ $entry->name }}"
                                                       @class(['form-control form-control-sm d-inline-block text-end', 'is-invalid' => $errors->has('clo.'.$entry->id.'.'.$index)]) style="width: 6rem">
                                                @error('clo.'.$entry->id.'.'.$index)
                                                    <div class="field-error">{{ $message }}</div>
                                                @enderror
                                            </td>
                                        @endforeach
                                    @else
                                        <td class="text-end">
                                            <label class="visually-hidden" for="mark-{{ $entry->id }}">Marks of {{ $entry->name }}</label>
                                            <input type="number" id="mark-{{ $entry->id }}" name="marks[{{ $entry->id }}]" value="{{ old('marks.'.$entry->id, $format($mark?->obtained)) }}" step="0.01" min="0" @disabled($entry->isDropped()) max="{{ (float) $exam->out_of }}"
                                                   @class(['form-control form-control-sm d-inline-block text-end', 'is-invalid' => $errors->has('marks.'.$entry->id)]) style="width: 7rem">
                                            @error('marks.'.$entry->id)
                                                <div class="field-error">{{ $message }}</div>
                                            @enderror
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="card-body d-flex gap-2">
                    <button type="submit" class="btn btn-accent"><i class="bi bi-check2 me-1"></i>Save marks</button>
                    <a href="{{ route('instructor.courses.results', $course) }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </div>
        </form>
    @endif
@endsection
