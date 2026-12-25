@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('instructor.courses.activities.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to activities</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
        $sampleErrors = $errors->getBag('samples');
    @endphp

    <h2 class="h5 mb-1">Sample papers: {{ $activity->title }} <span class="text-secondary fw-normal small">out of {{ $number($activity->total_marks) }}</span></h2>
    <p class="text-secondary small mb-3">
        For the course file: the paper with the highest marks, one near the class average and the lowest. The students are suggested from the marks
        @if ($average !== null)(average of the papers {{ $number($average) }})@endif; students who were absent or got 0 are left out. You can pick someone else. Upload photos of each page, or one PDF.
    </p>

    @if ($sampleErrors->any())
        <div class="alert alert-danger small">{{ $sampleErrors->first() }}</div>
    @endif

    @if ($picks === [] && $papers->isEmpty())
        <div class="alert alert-info">Give marks first (<a href="{{ route('instructor.courses.activities.marks', [$course, $activity]) }}">enter marks</a>); the students to sample are suggested from them.</div>
    @endif

    <div class="row g-3">
        @foreach (\App\Enums\Course\SamplePosition::cases() as $position)
            @php
                $pick = $picks[$position->value] ?? null;
                $saved = $papers->get($position->value, collect());
                $chosenId = old('position') === $position->value ? (int) old('course_roster_entry_id') : ($saved->first()?->course_roster_entry_id ?? $pick['entry']->id ?? null);
            @endphp
            <div class="col-lg-4">
                <div class="card h-100" data-sample="{{ $position->value }}">
                    <div class="card-header">
                        <h3 class="card-title mb-0">{{ $position->label() }}</h3>
                        @if ($pick)
                            <div class="small text-secondary">Suggested: {{ $pick['entry']->name }} ({{ $pick['entry']->roll_number }}), {{ $number($pick['marks']) }}</div>
                        @endif
                    </div>
                    <div class="card-body">
                        @if ($saved->isNotEmpty())
                            <div class="small fw-semibold mb-2">{{ $saved->first()->rosterEntry?->name ?? 'Student' }} ({{ $saved->first()->rosterEntry?->roll_number }})</div>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                @foreach ($saved as $paper)
                                    <div class="border rounded p-1 text-center" style="width: 6.5rem">
                                        <a href="{{ route('instructor.courses.activities.samples.file', [$course, $activity, $paper]) }}" target="_blank" rel="noopener">
                                            @if ($paper->isImage())
                                                <img src="{{ route('instructor.courses.activities.samples.file', [$course, $activity, $paper]) }}" alt="Page {{ $loop->iteration }}" class="img-fluid rounded" style="height: 5rem; object-fit: cover">
                                            @else
                                                <i class="bi bi-file-earmark-pdf fs-1"></i>
                                            @endif
                                        </a>
                                        <form method="POST" action="{{ route('instructor.courses.activities.samples.destroy', [$course, $activity, $paper]) }}" data-confirm="Remove this file?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-link btn-sm text-danger p-0" aria-label="Remove page {{ $loop->iteration }}">Remove</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <form method="POST" action="{{ route('instructor.courses.activities.samples.store', [$course, $activity]) }}" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="position" value="{{ $position->value }}">
                            <label for="sample-student-{{ $position->value }}" class="form-label small fw-semibold">Student</label>
                            <select id="sample-student-{{ $position->value }}" name="course_roster_entry_id" class="form-select form-select-sm mb-2" required>
                                <option value="">Choose…</option>
                                @foreach ($entries->reject(fn ($entry) => $entry->isDropped() && $entry->id !== $chosenId) as $entry)
                                    <option value="{{ $entry->id }}" @selected($chosenId === $entry->id)>{{ $entry->roll_number }} · {{ $entry->name }}</option>
                                @endforeach
                            </select>
                            <label for="sample-files-{{ $position->value }}" class="form-label small fw-semibold">{{ $saved->isNotEmpty() ? 'Add pages' : 'Photos or PDF' }}</label>
                            <input type="file" id="sample-files-{{ $position->value }}" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" class="form-control form-control-sm" required>
                            <div class="form-text">Up to 10 files, 5 MB each. Choosing another student replaces the saved paper.</div>
                            <button type="submit" class="btn btn-sm btn-accent mt-2"><i class="bi bi-upload me-1"></i>Upload</button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
