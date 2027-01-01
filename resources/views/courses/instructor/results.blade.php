@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('courses.show', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>Course page</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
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
        The parts add up to 100. The sessional parts (e.g. labs, assignments and quizzes) share the sessional total by percentage,
        and an exam's marks are scaled from the paper's total, e.g. 50, to its share of the 100, e.g. 35.
        In a part each activity counts equally unless you count it by marks.
    </p>

    @if ($uncounted->isNotEmpty())
        <div class="alert alert-warning" data-uncounted>
            <div class="fw-semibold"><i class="bi bi-exclamation-triangle me-1"></i>These have marks but don't count in the result</div>
            <ul class="small mb-1 ps-3">
                @foreach ($uncounted as $activity)
                    <li><a href="{{ route('instructor.courses.activities.edit', [$course, $activity]) }}">{{ $activity->title }}</a>:
                        {{ $activity->is_published ? 'no part counts the type “'.$activity->activity_type.'”' : 'it is a draft, so students can\'t see it' }}</li>
                @endforeach
            </ul>
            <div class="small">Open one to publish it or to choose the part it counts in. Students see these marks only in the classroom's Activities list, not on their Marks page.</div>
        </div>
    @endif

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
                    <span class="small text-secondary ms-2">Sessional 25 (shared equally by your activity types), Midterm 35 (paper out of 50), Final 40 (paper out of 120). You can change it after.</span>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Part</th>
                            <th scope="col">How it is marked</th>
                            <th scope="col" class="text-end">Marks</th>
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
                                <td class="text-end text-nowrap">
                                    @isset($percentages[$part->id])
                                        <span @class(['small me-1', 'text-danger' => (float) $part->weight === 0.0, 'text-secondary' => (float) $part->weight > 0])>{{ $number($percentages[$part->id]) }}%</span>
                                    @endisset
                                    {{ $number($part->weight) }}
                                </td>
                                @if ($canEdit)
                                    <td class="text-end text-nowrap">
                                        @if ($part->isExam())
                                            <a href="{{ route('instructor.courses.results.exam', [$course, $part]) }}" class="btn btn-sm btn-accent">Enter marks</a>
                                        @endif
                                        <a href="{{ route('instructor.courses.results', [$course, 'edit' => $part->id]) }}#part-form" class="btn btn-sm btn-outline-secondary" aria-label="Edit {{ $part->name }}"><i class="bi bi-pencil"></i></a>
                                        <form method="POST" action="{{ route('instructor.courses.results.destroy', [$course, $part]) }}" class="d-inline"
                                              data-confirm="{{ 'Remove “'.$part->name.'” from the scheme?'.($part->isExam() ? ' Its entered marks go too.' : ' The activities or quizzes and their marks stay; the other sessional parts share its marks.') }}">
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
            @if ($canEdit && $percentages !== [])
                @php
                    $sessionalErrors = $errors->getBag('sessional');
                    $sessionalParts = $assessments->filter->isSessional();
                    $shares = $sessionalParts->mapWithKeys(fn ($part) => [$part->id => (string) old('percent.'.$part->id, $number($percentages[$part->id]))])->all();
                    $fill = fn (array $weights) => array_map(fn ($percentage) => $number($percentage), \App\Services\Course\CourseResults::percentagesOf($weights));
                @endphp
                <form method="POST" action="{{ route('instructor.courses.results.sessional', $course) }}" class="card-body border-top" id="sessional-shares" style="scroll-margin-top: 6rem" data-sessional-shares
                      x-data="{ total: @js((string) old('total', $number($sheet['sessionalWeight'] ?: 25))), percent: @js((object) $shares),
                                sum() { return Math.round(Object.values(this.percent).reduce((sum, value) => sum + (parseFloat(value) || 0), 0) * 100) / 100; },
                                marks(value) { return Math.round((parseFloat(this.total) || 0) * (parseFloat(value) || 0)) / 100; } }">
                    @csrf
                    @method('PUT')
                    <h4 class="h6 mb-1">Sessional shares</h4>
                    <p class="small text-secondary">Set the sessional total and each part's percentage of it. The percentages add up to 100%; the marks are worked out for you.
                        “Count the best 5” keeps each student's 5 best marks in that part; leave it empty to count all.</p>
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <label for="sessional-total" class="fw-semibold me-auto">Sessional total</label>
                        <input type="number" id="sessional-total" name="total" x-model="total" step="0.01" min="0.01" max="100"
                               @class(['form-control form-control-sm text-end flex-shrink-0', 'is-invalid' => $sessionalErrors->has('total')]) style="width: 6rem">
                        <span class="small text-secondary text-nowrap flex-shrink-0" style="width: 6.25rem">marks</span>
                    </div>
                    @foreach ($sessionalParts as $part)
                        <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-2" data-share="{{ $part->name }}">
                            <div style="flex: 1 1 13rem">
                                <label for="percent-{{ $part->id }}">{{ $part->name }}</label>
                                <div class="d-flex flex-wrap align-items-center gap-1 small text-secondary">
                                    <label for="best-{{ $part->id }}">Count the best</label>
                                    <input type="number" id="best-{{ $part->id }}" name="best[{{ $part->id }}]" min="1" max="50" value="{{ old('best.'.$part->id, $part->count_best) }}" placeholder="all"
                                           @class(['form-control form-control-sm text-center px-1 py-0', 'is-invalid' => $sessionalErrors->has('best.'.$part->id)]) style="width: 3.25rem">
                                    <span>of {{ $itemCounts[$part->id] }}</span>
                                </div>
                            </div>
                            <div class="input-group input-group-sm flex-shrink-0" style="width: 6rem">
                                <input type="number" id="percent-{{ $part->id }}" name="percent[{{ $part->id }}]" x-model="percent[{{ $part->id }}]" step="0.01" min="0" max="100"
                                       @class(['form-control text-end px-1', 'is-invalid' => $sessionalErrors->has('percent.'.$part->id)])>
                                <span class="input-group-text px-2">%</span>
                            </div>
                            <span class="small text-secondary text-nowrap flex-shrink-0" style="width: 6.25rem">= <span x-text="marks(percent[{{ $part->id }}])">{{ $number($part->weight) }}</span> marks</span>
                        </div>
                    @endforeach
                    <div class="d-flex align-items-center gap-2 border-top pt-2 fw-semibold">
                        <span class="me-auto">Total</span>
                        <span class="text-end" style="width: 6rem" :class="Math.abs(sum() - 100) > 0.05 ? 'text-danger' : 'text-success'"><span x-text="sum()">100</span>%</span>
                        <span class="small text-nowrap flex-shrink-0" style="width: 6.25rem">= <span x-text="marks(sum())">{{ $number($sheet['sessionalWeight']) }}</span> marks</span>
                    </div>
                    @if ($sessionalErrors->any())
                        <div class="field-error">{{ $sessionalErrors->first() }}</div>
                    @endif
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="submit" class="btn btn-accent" :disabled="Math.abs(sum() - 100) > 0.05">Save shares</button>
                        @if ($suggested)
                            <button type="button" class="btn btn-outline-secondary" @click="percent = @js((object) $fill($suggested['equal']))">Equal</button>
                            @if ($suggested['by_count'] !== [])
                                <button type="button" class="btn btn-outline-secondary" title="{{ $sessionalParts->map(fn ($part) => $part->name.': '.$suggested['items'][$part->id])->implode(', ') }}"
                                        @click="percent = @js((object) $fill($suggested['by_count']))">By number of items</button>
                            @endif
                        @endif
                    </div>
                </form>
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
                    <div class="col-sm-3" x-show="kind === 'exam'" x-cloak>
                        <label for="part-weight" class="form-label fw-semibold">Worth in the total</label>
                        <input type="number" id="part-weight" name="weight" step="0.01" min="0.01" max="100" value="{{ old('weight', $editing ? $number($editing->weight) : '') }}" placeholder="e.g. 35"
                               @class(['form-control', 'is-invalid' => $partErrors->has('weight')])>
                        <div class="field-error">{{ $partErrors->first('weight') }}</div>
                    </div>
                    <div class="col-sm-4" x-show="kind === 'exam'" x-cloak>
                        <label for="part-out-of" class="form-label fw-semibold">Marks out of</label>
                        <input type="number" id="part-out-of" name="out_of" step="0.01" min="0.01" max="1000" value="{{ old('out_of', $editing?->out_of !== null ? $number($editing->out_of) : '') }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('out_of')]) placeholder="e.g. 50">
                        <div class="field-error">{{ $partErrors->first('out_of') }}</div>
                        <div class="option-help">The paper's total. Marks are scaled from it.</div>
                    </div>
                    <div class="col-sm-4" x-show="kind === 'exam'" x-cloak>
                        <label for="part-held-on" class="form-label fw-semibold">Exam date <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="date" id="part-held-on" name="held_on" value="{{ old('held_on', $editing?->held_on?->toDateString()) }}"
                               @class(['form-control', 'is-invalid' => $partErrors->has('held_on')])>
                        <div class="field-error">{{ $partErrors->first('held_on') }}</div>
                        <div class="option-help">You can add it later.</div>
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
                    <div class="col-12 small text-secondary" x-show="kind !== 'exam'" x-cloak>You set its percentage under Sessional shares{{ $editing ? '' : ' after adding it' }}.</div>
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

    @if ($marksEmails)
        @include('courses.instructor.partials.email-marks')
    @endif

    <div class="card" data-result-sheet>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Result sheet</h3>
            @if ($sheet['rows'] !== [] && $assessments->isNotEmpty())
                <a href="{{ route('instructor.courses.results.cms', $course) }}" class="btn btn-sm btn-accent"><i class="bi bi-table me-1"></i>University CMS sheet</a>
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
                            <tr @class(['row-dropped' => $row['entry']->isDropped()]) data-result-row="{{ $row['entry']->roll_number }}">
                                <td>{{ $loop->iteration }}</td>
                                <td class="font-monospace">{{ $row['entry']->roll_number }}</td>
                                <td>@if ($row['entry']->isDropped()){{ $row['entry']->name }}@else<a href="{{ route('instructor.courses.results.student', [$course, $row['entry']]) }}">{{ $row['entry']->name }}</a>@endif @if ($row['entry']->isDropped()) <span class="badge badge-dropped">Dropped</span>@endif</td>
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
                Activities count once graded, or as 0 once due without work handed in; online quizzes count each student's best attempt, or 0 if not taken; <i class="bi bi-hourglass-split text-warning"></i> marks work still to grade. Hover a mark for details; click a name for the student's marks sheet, to download or email it.
            </div>
        @endif
    </div>
@endsection
