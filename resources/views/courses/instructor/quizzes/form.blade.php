@extends('layouts.member')

@section('title', $quiz->exists ? $quiz->title : 'New quiz')

@section('page_actions')
    @if ($quiz->exists)
        <a href="{{ route('instructor.courses.quizzes.results', [$course, $quiz]) }}" class="btn btn-outline-accent"><i class="bi bi-bar-chart me-1"></i>Results</a>
    @endif
    <a href="{{ route('instructor.courses.quizzes.index', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to quizzes</a>
@endsection

@section('member_content')
    @php
        $canEdit ??= true;
        $submittedCount ??= 0;
        $questionErrors = $errors->getBag('question');
    @endphp

    <p class="text-secondary mb-4">For <strong>{{ $course->title }}</strong> &middot; pass mark {{ $course->pass_mark }}%</p>

    @if ($submittedCount > 0)
        <div class="alert alert-info small"><i class="bi bi-info-circle me-1"></i>{{ $submittedCount }} {{ \Illuminate\Support\Str::plural('attempt', $submittedCount) }} already submitted. Changing questions doesn't change those scores.</div>
    @endif

    <form method="POST" novalidate action="{{ $quiz->exists ? route('instructor.courses.quizzes.update', [$course, $quiz]) : route('instructor.courses.quizzes.store', $course) }}">
        @csrf
        @if ($quiz->exists)
            @method('PUT')
        @endif
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title mb-0">Quiz details</h3></div>
            <div class="card-body">
                <fieldset class="row g-3" @disabled(! $canEdit)>
                    <div class="col-md-7">
                        <label for="title" class="form-label fw-semibold">Title</label>
                        <input type="text" id="title" name="title" maxlength="255" value="{{ old('title', $quiz->title) }}" required
                               @class(['form-control', 'is-invalid' => $errors->has('title')]) placeholder="e.g. Week 1 check">
                        <div class="field-error">{{ $errors->first('title') }}</div>
                    </div>
                    <div class="col-md-5">
                        <label for="course_section_id" class="form-label fw-semibold">Place</label>
                        <select id="course_section_id" name="course_section_id" @class(['form-select', 'is-invalid' => $errors->hasAny(['course_section_id', 'placement'])])>
                            @foreach ($course->sections as $section)
                                <option value="{{ $section->id }}" @selected((string) old('course_section_id', $quiz->course_section_id) === (string) $section->id)>End of: {{ $section->title }}</option>
                            @endforeach
                            <option value="" @selected(old('course_section_id', $quiz->course_section_id) === null || old('course_section_id') === '')>Final quiz (end of the course)</option>
                        </select>
                        <div class="field-error">{{ $errors->first('course_section_id') ?: $errors->first('placement') }}</div>
                    </div>
                    <div class="col-12">
                        <label for="description" class="form-label fw-semibold">Instructions <span class="text-secondary fw-normal">(optional)</span></label>
                        <textarea id="description" name="description" rows="2" maxlength="2000" class="form-control"
                                  placeholder="What it covers, and anything students should know before starting.">{{ old('description', $quiz->description) }}</textarea>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="time_limit_minutes" class="form-label fw-semibold">Time limit <span class="text-secondary fw-normal">(optional)</span></label>
                        <div class="input-group">
                            <input type="number" id="time_limit_minutes" name="time_limit_minutes" min="1" max="600" value="{{ old('time_limit_minutes', $quiz->time_limit_minutes) }}"
                                   @class(['form-control', 'is-invalid' => $errors->has('time_limit_minutes')]) placeholder="None">
                            <span class="input-group-text">min</span>
                        </div>
                        <div class="field-error">{{ $errors->first('time_limit_minutes') }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="max_attempts" class="form-label fw-semibold">Attempts <span class="text-secondary fw-normal">(optional)</span></label>
                        <input type="number" id="max_attempts" name="max_attempts" min="1" max="20" value="{{ old('max_attempts', $quiz->max_attempts) }}"
                               @class(['form-control', 'is-invalid' => $errors->has('max_attempts')]) placeholder="No limit">
                        <div class="field-error">{{ $errors->first('max_attempts') }}</div>
                    </div>
                    <div class="col-lg-6 d-flex flex-column justify-content-end gap-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_required" name="is_required" value="1" @checked(old('is_required', $quiz->is_required))>
                            <label class="form-check-label" for="is_required">Required to finish the course</label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="shuffle_questions" name="shuffle_questions" value="1" @checked(old('shuffle_questions', $quiz->shuffle_questions))>
                            <label class="form-check-label" for="shuffle_questions">Shuffle questions and options for each attempt</label>
                        </div>
                        @if ($quiz->exists)
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="is_published" name="is_published" value="1" @checked(old('is_published', $quiz->is_published))>
                                <label class="form-check-label" for="is_published">Published: students can take it</label>
                            </div>
                        @endif
                        <div class="field-error">{{ $errors->first('is_published') }}</div>
                    </div>
                    @if ($canEdit)
                        <div class="col-12">
                            <button type="submit" class="btn btn-accent">{{ $quiz->exists ? 'Save the quiz' : 'Save and add questions' }}</button>
                        </div>
                    @endif
                </fieldset>
            </div>
        </div>
    </form>

    @if ($quiz->exists)
        <h2 class="h5 mb-3">Questions <span class="badge bg-label-primary ms-1">{{ $quiz->questions->count() }}</span></h2>

        @foreach ($quiz->questions as $question)
            <div class="card mb-3 quiz-question" id="question-{{ $question->id }}" x-data="{ editing: @js(old('form') === 'question-'.$question->id) }">
                <div class="card-body">
                    <div x-show="!editing">
                        <div class="d-flex align-items-start gap-2">
                            <div class="me-auto">
                                <div class="small text-secondary">Question {{ $loop->iteration }} &middot; {{ $question->type->label() }} &middot; {{ $question->points }} {{ \Illuminate\Support\Str::plural('point', $question->points) }}</div>
                                <div class="fw-semibold">{!! nl2br(e($question->prompt)) !!}</div>
                            </div>
                            @if ($canEdit)
                                <div class="d-flex gap-1">
                                    @foreach (['up' => 'bi-arrow-up', 'down' => 'bi-arrow-down'] as $direction => $icon)
                                        <form method="POST" action="{{ route('instructor.courses.quizzes.questions.move', [$course, $quiz, $question]) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Move question {{ $loop->parent->iteration }} {{ $direction }}"
                                                    @disabled(($direction === 'up' && $loop->parent->first) || ($direction === 'down' && $loop->parent->last))><i class="bi {{ $icon }}"></i></button>
                                        </form>
                                    @endforeach
                                    <button type="button" class="btn btn-sm btn-outline-accent" @click="editing = true" aria-label="Edit question {{ $loop->iteration }}"><i class="bi bi-pencil"></i></button>
                                    <form method="POST" action="{{ route('instructor.courses.quizzes.questions.destroy', [$course, $quiz, $question]) }}" data-confirm="Delete this question?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete question {{ $loop->iteration }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                        <ul class="list-unstyled mt-2 mb-0 quiz-options-preview">
                            @foreach ($question->options as $option)
                                <li @class(['py-1', 'text-success fw-semibold' => $option->is_correct])>
                                    <i class="bi {{ $option->is_correct ? 'bi-check-circle-fill' : 'bi-circle' }} me-1"></i>{{ $option->text }}
                                </li>
                            @endforeach
                        </ul>
                        @if ($question->explanation)
                            <div class="small text-secondary mt-2"><i class="bi bi-lightbulb me-1"></i>{{ $question->explanation }}</div>
                        @endif
                    </div>
                    @if ($canEdit)
                        <form method="POST" action="{{ route('instructor.courses.quizzes.questions.update', [$course, $quiz, $question]) }}" x-show="editing" x-cloak>
                            @csrf
                            @method('PUT')
                            @include('courses.instructor.quizzes.question-fields', ['formId' => 'question-'.$question->id, 'question' => $question, 'errorBag' => $questionErrors])
                            <div class="mt-3 d-flex gap-2">
                                <button type="submit" class="btn btn-sm btn-accent">Save the question</button>
                                <button type="button" class="btn btn-sm btn-link text-secondary" @click="editing = false">Cancel</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach

        @if ($canEdit)
            <div class="card mb-4" id="new-question">
                <div class="card-header"><h3 class="card-title mb-0">Add a question</h3></div>
                <div class="card-body">
                    <form method="POST" action="{{ route('instructor.courses.quizzes.questions.store', [$course, $quiz]) }}">
                        @csrf
                        @include('courses.instructor.quizzes.question-fields', ['formId' => 'new-question', 'question' => new \App\Models\Course\QuizQuestion, 'errorBag' => $questionErrors])
                        <button type="submit" class="btn btn-accent mt-3"><i class="bi bi-plus-lg me-1"></i>Add the question</button>
                    </form>
                </div>
            </div>

            <form method="POST" action="{{ route('instructor.courses.quizzes.destroy', [$course, $quiz]) }}" class="text-end"
                  data-confirm="{{ 'Delete the quiz "'.$quiz->title.'" with its questions and every student\'s results?' }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-link btn-sm text-danger"><i class="bi bi-trash me-1"></i>Delete the quiz</button>
            </form>
        @endif

        @push('scripts')
            <script>
                document.addEventListener('alpine:init', () => {
                    // Answer options of one question: add, remove, and tick the right ones (only one for "one right answer").
                    Alpine.data('quizQuestion', (state) => ({
                        ...state,
                        toggle(index) {
                            const turnOn = !this.options[index].correct;
                            if (this.type === 'single') {
                                this.options.forEach((option) => (option.correct = false));
                            }
                            this.options[index].correct = turnOn;
                        },
                        fixSingle() {
                            if (this.type !== 'single') {
                                return;
                            }
                            const first = this.options.findIndex((option) => option.correct);
                            this.options.forEach((option, index) => (option.correct = index === first));
                        },
                        add() {
                            if (this.options.length < this.max) {
                                this.options.push({ id: null, text: '', correct: false });
                            }
                        },
                        remove(index) {
                            if (this.options.length > 2) {
                                this.options.splice(index, 1);
                            }
                        },
                    }));
                });
            </script>
        @endpush
    @endif
@endsection
