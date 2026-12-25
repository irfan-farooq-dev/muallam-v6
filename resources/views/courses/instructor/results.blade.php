@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-link text-secondary"><i class="bi bi-arrow-left me-1"></i>My courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $partErrors = $errors->getBag('assessment');
        $assessments = $sheet['assessments'];
        $kind = old('kind', $editing?->kind->value ?? 'activities');
        $number = fn ($value) => \App\Models\Course\CourseAssessment::number((float) $value);
    @endphp

    @if ($canEdit)
        @include('courses.instructor.partials.hidden-marks', ['from' => 'results'])
    @endif

    <p class="text-secondary mb-4">
        Set how the course is marked: sessional categories made of your activities (one activity type, e.g. Quiz,
        or several together, e.g. Lab and Assignment) or of your online quizzes, and exams whose marks you enter out of any total. Every part is scaled to its weight;
        the parts add up to 100. In a category each activity counts equally unless you count it by marks.
    </p>

    <div class="card mb-4" data-scheme>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Marks scheme</h3>
            <span @class(['small', 'text-danger fw-semibold' => $assessments->isNotEmpty() && abs($sheet['weight'] - 100) > 0.001, 'text-secondary' => abs($sheet['weight'] - 100) <= 0.001])>
                Total weight {{ $number($sheet['weight']) }} / 100
            </span>
        </div>
        @if ($assessments->isEmpty())
            <div class="card-body">
                <p class="text-secondary mb-3">No marks scheme yet.</p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('instructor.courses.results.university-scheme', $course) }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-accent">Use the university scheme</button>
                    </form>
                    <span class="small text-secondary ms-2">Sessional 25 (shared equally by your activity types), Midterm 35, Final 40. You can change it after.</span>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Part</th>
                            <th scope="col">How it is marked</th>
                            <th scope="col" class="text-end">Weight</th>
                            @if ($canEdit)
                                <th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assessments as $part)
                            <tr data-part="{{ $part->name }}">
                                <td class="fw-semibold">{{ $part->name }} <span class="badge bg-label-{{ $part->isExam() ? 'primary' : 'info' }} fw-normal">{{ $part->isExam() ? 'Exam' : 'Sessional' }}</span></td>
                                <td class="small text-secondary">{{ $part->ruleLabel() }}</td>
                                <td class="text-end">{{ $number($part->weight) }}</td>
                                @if ($canEdit)
                                    <td class="text-end text-nowrap">
                                        @if ($part->isExam())
                                            <a href="{{ route('instructor.courses.results.exam', [$course, $part]) }}" class="btn btn-sm btn-accent">Enter marks</a>
                                        @endif
                                        <a href="{{ route('instructor.courses.results', [$course, 'edit' => $part->id]) }}#part-form" class="btn btn-sm btn-outline-secondary" aria-label="Edit {{ $part->name }}"><i class="bi bi-pencil"></i></a>
                                        <form method="POST" action="{{ route('instructor.courses.results.destroy', [$course, $part]) }}" class="d-inline"
                                              data-confirm="{{ 'Remove “'.$part->name.'” from the scheme?'.($part->isExam() ? ' Its entered marks go too.' : ' The activities or quizzes and their marks stay.') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $part->name }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($sheet['sessionalWeight'] > 0)
                            <tr class="small text-secondary">
                                <td colspan="2">Sessional (all categories)</td>
                                <td class="text-end">{{ $number($sheet['sessionalWeight']) }}</td>
                                @if ($canEdit)
                                    <td></td>
                                @endif
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
            @if ($canEdit && $suggested)
                @php
                    $sessionalParts = $assessments->reject->isExam();
                    $describe = fn (array $weights) => $sessionalParts->map(fn ($part) => $part->name.' '.$number($weights[$part->id] ?? 0))->implode(', ');
                @endphp
                <details class="card-body border-top" data-suggest-weights>
                    <summary class="small fw-semibold">Not sure how to share the sessional {{ $number($suggested['total']) }}? Suggest weights</summary>
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-semibold">Equally per part</div>
                                <div class="small text-secondary mb-2">Each part weighs the same, however many items it has. {{ $describe($suggested['equal']) }}.</div>
                                <form method="POST" action="{{ route('instructor.courses.results.suggest-weights', $course) }}">
                                    @csrf
                                    <input type="hidden" name="mode" value="equal">
                                    <button type="submit" class="btn btn-sm btn-outline-accent">Use these</button>
                                </form>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-semibold">By how many items each part has</div>
                                @if ($suggested['by_count'] === [])
                                    <div class="small text-secondary">Add some activities or quizzes first.</div>
                                @else
                                    <div class="small text-secondary mb-2">
                                        Every item weighs about the same ({{ $sessionalParts->map(fn ($part) => $part->name.': '.$suggested['items'][$part->id])->implode(', ') }}). {{ $describe($suggested['by_count']) }}.
                                    </div>
                                    <form method="POST" action="{{ route('instructor.courses.results.suggest-weights', $course) }}">
                                        @csrf
                                        <input type="hidden" name="mode" value="by_count">
                                        <button type="submit" class="btn btn-sm btn-outline-accent">Use these</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="small text-secondary mt-2">Only the sessional parts change; the total stays {{ $number($suggested['total']) }}. Items count from the best N where you set it.</div>
                </details>
            @endif
        @endif
    </div>

    @if ($canEdit)
        <div class="card mb-4" id="part-form" x-data="{ open: @js($editing !== null || $partErrors->any()), kind: @js($kind) }">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h3 class="card-title mb-0">{{ $editing ? 'Edit '.$editing->name : 'Add a part' }}</h3>
                @if ($editing)
                    <a href="{{ route('instructor.courses.results', $course) }}" class="small">Cancel</a>
                @else
                    <button type="button" class="btn btn-sm btn-outline-accent" x-show="!open" @click="open = true"><i class="bi bi-plus-lg me-1"></i>Add a part</button>
                @endif
            </div>
            <div class="card-body" x-show="open" @unless ($editing !== null || $partErrors->any()) x-cloak @endunless>
                <form method="POST" action="{{ $editing ? route('instructor.courses.results.update', [$course, $editing]) : route('instructor.courses.results.store', $course) }}" class="row g-3 align-items-start">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @else
                        <div class="col-12">
                            <div class="btn-group" role="radiogroup" aria-label="Kind of part">
                                <input type="radio" class="btn-check" name="kind" id="kind-activities" value="activities" x-model="kind">
                                <label class="btn btn-outline-accent" for="kind-activities">Sessional category (activities)</label>
                                <input type="radio" class="btn-check" name="kind" id="kind-quizzes" value="quizzes" x-model="kind">
                                <label class="btn btn-outline-accent" for="kind-quizzes">Sessional category (online quizzes)</label>
                                <input type="radio" class="btn-check" name="kind" id="kind-exam" value="exam" x-model="kind">
                                <label class="btn btn-outline-accent" for="kind-exam">Exam (enter marks)</label>
                            </div>
                        </div>
                    @endif
                    <div class="col-sm-5">
                        <label for="part-name" class="form-label fw-semibold">Name</label>
                        <input type="text" id="part-name" name="name" maxlength="{{ \App\Models\Course\CourseAssessment::NAME_MAX }}" value="{{ old('name', $editing?->name) }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('name')]) placeholder="e.g. Assignments, Midterm">
                        <div class="field-error">{{ $partErrors->first('name') }}</div>
                    </div>
                    <div class="col-sm-3">
                        <label for="part-weight" class="form-label fw-semibold">Weight</label>
                        <input type="number" id="part-weight" name="weight" step="0.01" min="0.01" max="100" value="{{ old('weight', $editing ? $number($editing->weight) : '') }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('weight')])>
                        <div class="field-error">{{ $partErrors->first('weight') }}</div>
                    </div>
                    <div class="col-sm-4" x-show="kind === 'exam'" x-cloak>
                        <label for="part-out-of" class="form-label fw-semibold">Marks out of</label>
                        <input type="number" id="part-out-of" name="out_of" step="0.01" min="0.01" max="1000" value="{{ old('out_of', $editing?->out_of !== null ? $number($editing->out_of) : '') }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('out_of')]) placeholder="e.g. 50">
                        <div class="field-error">{{ $partErrors->first('out_of') }}</div>
                        <div class="option-help">The paper's total; marks are scaled to the weight.</div>
                    </div>
                    <div class="col-sm-4" x-show="kind === 'activities'" x-cloak>
                        <label for="part-type" class="form-label fw-semibold">Activity type</label>
                        <input type="text" id="part-type" name="activity_type" maxlength="255" list="activity-types" value="{{ old('activity_type', $editing?->activity_type) }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('activity_type')]) placeholder="e.g. Assignment">
                        <datalist id="activity-types">
                            @foreach ($activityTypes as $type)
                                <option value="{{ $type }}"></option>
                            @endforeach
                        </datalist>
                        <div class="field-error">{{ $partErrors->first('activity_type') }}</div>
                        <div class="option-help">Several types in one part: separate them with commas, e.g. Lab, Assignment.</div>
                    </div>
                    <div class="col-sm-4 small text-secondary" x-show="kind === 'quizzes'" x-cloak>
                        Counts every published quiz on the Quizzes tab: each student's best submitted attempt; a quiz not taken counts as 0.
                    </div>
                    <div class="col-12" x-show="kind !== 'exam'" x-cloak>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="part-by-marks" name="weigh_by_marks" value="1" @checked(old('weigh_by_marks', $editing?->weigh_by_marks))>
                            <label class="form-check-label" for="part-by-marks">Count them by their marks</label>
                        </div>
                        <div class="option-help">Off: each one counts the same (a 10-mark and a 50-mark lab weigh alike). On: a 50-mark lab counts five times a 10-mark one.</div>
                        <label for="part-best" class="form-label fw-semibold mt-3">Count only the best</label>
                        <div class="d-flex align-items-center gap-2">
                            <input type="number" id="part-best" name="count_best" min="1" max="50" value="{{ old('count_best', $editing?->count_best) }}" placeholder="all"
                                   @class(['form-control', 'is-invalid' => $partErrors->has('count_best')]) style="width: 6rem">
                            <span class="small text-secondary">per student, e.g. 5 for "best 5 of 7 quizzes". Empty counts them all.</span>
                        </div>
                        <div class="field-error">{{ $partErrors->first('count_best') }}</div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-accent">{{ $editing ? 'Save' : 'Add to scheme' }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @unless ($hasRoster)
        <div class="alert alert-info">
            Results follow the <a href="{{ route('instructor.courses.roster', $course) }}">Roster</a>. Activity marks are matched through the student's account once they join.
        </div>
    @endunless

    <div class="card" data-result-sheet>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Result sheet</h3>
            @if ($canEdit)
                <form method="POST" action="{{ route('instructor.courses.results.visibility', $course) }}" class="d-flex align-items-center gap-2">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="results_visible" value="{{ $course->results_visible ? 0 : 1 }}">
                    <span class="small text-secondary">{{ $course->results_visible ? 'Students see their marks.' : 'Hidden from students.' }}</span>
                    <button type="submit" class="btn btn-sm btn-outline-secondary">{{ $course->results_visible ? 'Hide from students' : 'Show students their marks' }}</button>
                </form>
            @endif
            @if ($sheet['rows'] !== [] && $assessments->isNotEmpty())
                <a href="{{ route('instructor.courses.results.export', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-download me-1"></i>Download CSV</a>
            @endif
        </div>
        @if ($sheet['rows'] === [] || $assessments->isEmpty())
            <div class="card-body text-secondary">The sheet appears once there is a marks scheme and students on the roster.</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0 small text-nowrap">
                    <thead>
                        <tr>
                            <th scope="col">Sr.</th>
                            <th scope="col">Roll No</th>
                            <th scope="col">Name</th>
                            @foreach ($assessments as $part)
                                <th scope="col" class="text-center">{{ $part->name }}<div class="fw-normal text-secondary">{{ $number($part->weight) }}</div></th>
                            @endforeach
                            @if ($sheet['sessionalWeight'] > 0)
                                <th scope="col" class="text-center">Sessional<div class="fw-normal text-secondary">{{ $number($sheet['sessionalWeight']) }}</div></th>
                            @endif
                            <th scope="col" class="text-center">Total<div class="fw-normal text-secondary">{{ $number($sheet['weight']) }}</div></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sheet['rows'] as $row)
                            <tr @class(['text-secondary' => $row['entry']->isDropped()]) data-result-row="{{ $row['entry']->roll_number }}">
                                <td>{{ $loop->iteration }}</td>
                                <td class="font-monospace">{{ $row['entry']->roll_number }}</td>
                                <td>{{ $row['entry']->name }}@if ($row['entry']->isDropped()) <span class="badge bg-label-secondary">Dropped</span>@endif</td>
                                @foreach ($assessments as $part)
                                    @php($cell = $row['parts'][$part->id])
                                    <td class="text-center" title="{{ $cell['detail'] }}">
                                        {{ $cell['score'] === null ? '–' : $number($cell['score']) }}
                                        @if ($cell['pending'] > 0)
                                            <i class="bi bi-hourglass-split text-warning" aria-label="{{ $cell['pending'] }} to grade"></i>
                                        @endif
                                    </td>
                                @endforeach
                                @if ($sheet['sessionalWeight'] > 0)
                                    <td class="text-center">{{ $row['sessional'] === null ? '–' : $number($row['sessional']) }}</td>
                                @endif
                                <td class="text-center fw-semibold">{{ $row['total'] === null ? '–' : $number($row['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-body small text-secondary pt-2">
                Activities count once graded, or as 0 once due without work handed in; online quizzes count each student's best attempt, or 0 if not taken; <i class="bi bi-hourglass-split text-warning"></i> marks work still to grade. Hover a mark for details.
            </div>
        @endif
    </div>
@endsection
