@extends('layouts.app')

@section('title', $quiz->title.' · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container site-container" style="max-width: 860px;">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], [$quiz->title]]" />

            <div class="mb-4">
                <div class="small text-secondary mb-1">{{ $quiz->isFinal() ? 'Final quiz' : 'Quiz · '.$quiz->section?->title }}</div>
                <h1 class="h3 mb-2">{{ $quiz->title }}</h1>
                <div class="d-flex flex-wrap gap-2 small">
                    <span class="badge bg-label-secondary">{{ $quiz->questions_count }} {{ \Illuminate\Support\Str::plural('question', $quiz->questions_count) }}</span>
                    <span class="badge bg-label-secondary">Pass mark {{ $course->pass_mark }}%</span>
                    @if ($quiz->time_limit_minutes)
                        <span class="badge bg-label-secondary"><i class="bi bi-stopwatch me-1"></i>{{ $quiz->time_limit_minutes }} min</span>
                    @endif
                    <span class="badge {{ $quiz->is_required ? 'bg-label-primary' : 'bg-label-secondary' }}">{{ $quiz->is_required ? 'Required' : 'Optional' }}</span>
                    @if ($attemptsLeft !== null)
                        <span class="badge bg-label-warning">{{ $attemptsLeft }} {{ \Illuminate\Support\Str::plural('attempt', $attemptsLeft) }} left</span>
                    @endif
                </div>
            </div>

            @if ($open)
                {{-- Taking the quiz. Answers are kept in this browser until submitted, in case the page is reloaded. --}}
                @php($deadline = $open->deadline())
                <form method="POST" action="{{ route('classroom.quizzes.submit', [$course, $quiz, $open]) }}" id="quiz-form"
                      data-confirm="Submit your answers? You can't change them afterwards." data-confirm-tone="primary"
                      x-data="quizTaking(@js(['key' => 'muallam-quiz-'.$open->id, 'deadline' => $deadline?->toIso8601String()]))">
                    @csrf
                    @if ($deadline)
                        <div class="quiz-timer alert alert-warning d-flex align-items-center gap-2 py-2" role="timer" aria-live="off">
                            <i class="bi bi-stopwatch"></i> Time left: <strong x-text="remaining">{{ $quiz->time_limit_minutes }}:00</strong>
                            <span class="small ms-auto">Your answers are sent automatically when time runs out.</span>
                        </div>
                    @endif

                    @foreach ($questions as $question)
                        <fieldset class="card mb-3" data-question="{{ $question->id }}">
                            <div class="card-body">
                                <legend class="fs-6 mb-3">
                                    <span class="small text-secondary d-block">
                                        Question {{ $loop->iteration }} of {{ $questions->count() }} &middot; {{ $question->points }} {{ \Illuminate\Support\Str::plural('point', $question->points) }}
                                        @if ($question->type === \App\Enums\Course\QuestionType::Multiple) &middot; tick all that apply @endif
                                    </span>
                                    <span class="fw-semibold">{!! nl2br(e($question->prompt)) !!}</span>
                                </legend>
                                @foreach ($question->options as $option)
                                    <label class="quiz-answer">
                                        <input type="{{ $question->type === \App\Enums\Course\QuestionType::Multiple ? 'checkbox' : 'radio' }}"
                                               class="form-check-input mt-1" name="answers[{{ $question->id }}][]" value="{{ $option->id }}">
                                        <span>{{ $option->text }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach

                    <button type="submit" class="btn btn-accent btn-lg"><i class="bi bi-send me-1"></i>Submit my answers</button>
                </form>
            @elseif ($review)
                @php($passed = (bool) $review->passed)
                <div @class(['alert d-flex flex-wrap align-items-center gap-3', 'alert-success' => $passed, 'alert-warning' => ! $passed]) data-quiz-result>
                    <div class="display-6 fw-semibold mb-0">{{ $review->percent }}%</div>
                    <div class="me-auto">
                        <div class="fw-semibold">{{ $passed ? 'Passed' : 'Not passed yet' }}</div>
                        <div class="small">{{ rtrim(rtrim(number_format((float) $review->score, 2), '0'), '.') }} of {{ rtrim(rtrim(number_format((float) $review->max_score, 2), '0'), '.') }} points &middot; pass mark {{ $review->pass_mark }}% &middot; <x-local-time :at="$review->submitted_at" /></div>
                    </div>
                    <a href="{{ route('classroom.quizzes.show', [$course, $quiz]) }}" class="btn btn-sm btn-outline-secondary">Back to the quiz</a>
                </div>
                @unless ($showRightAnswers)
                    <p class="small text-secondary">You can see which answers were right or wrong. The right answers are shown once you pass{{ $attemptsLeft !== null ? ' or have no attempts left' : '' }}.</p>
                @endunless

                @foreach ($reviewQuestions as $question)
                    @php($chosen = collect($review->answers[$question->id] ?? [])->map(fn ($id) => (int) $id))
                    @php($isRight = $reviewMarks['correct'][$question->id] ?? false)
                    <div class="card mb-3" data-review-question="{{ $question->id }}">
                        <div class="card-body">
                            <div class="d-flex align-items-start gap-2 mb-2">
                                <i class="bi {{ $isRight ? 'bi-check-circle-fill text-success' : 'bi-x-circle-fill text-danger' }} fs-5"></i>
                                <div class="fw-semibold">{!! nl2br(e($question->prompt)) !!}</div>
                            </div>
                            @foreach ($question->options as $option)
                                @php($wasChosen = $chosen->contains($option->id))
                                <div @class([
                                    'quiz-answer',
                                    'is-right' => $showRightAnswers ? $option->is_correct : ($wasChosen && $isRight),
                                    'is-wrong' => $wasChosen && ! $option->is_correct && ($showRightAnswers || ! $isRight),
                                ])>
                                    <i class="bi {{ $wasChosen ? 'bi-record-circle' : 'bi-circle' }} mt-1" aria-hidden="true"></i>
                                    <span>{{ $option->text }}@if ($wasChosen) <span class="visually-hidden">(your answer)</span>@endif</span>
                                </div>
                            @endforeach
                            @if ($question->explanation)
                                <div class="small text-secondary mt-2"><i class="bi bi-lightbulb me-1"></i>{{ $question->explanation }}</div>
                            @endif
                        </div>
                    </div>
                @endforeach
            @else
                <div class="card mb-4">
                    <div class="card-body p-4">
                        @if ($quiz->description)
                            <p>{!! nl2br(e($quiz->description)) !!}</p>
                        @endif
                        @if ($hasPassed)
                            <p class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>You've passed this quiz (best {{ $history->max('percent') }}%).</p>
                        @elseif ($history->isNotEmpty())
                            <p class="text-secondary">Your best so far: {{ $history->max('percent') }}%. You need {{ $course->pass_mark }}% to pass.</p>
                        @endif
                        @if ($quiz->time_limit_minutes)
                            <p class="small text-secondary"><i class="bi bi-stopwatch me-1"></i>Once you start, you have {{ $quiz->time_limit_minutes }} minutes. Leaving the page doesn't stop the clock.</p>
                        @endif
                        @if ($attemptsLeft === 0)
                            <p class="text-secondary mb-0">You have used all your attempts.</p>
                        @elseif ($quiz->questions_count === 0)
                            <p class="text-secondary mb-0">This quiz has no questions yet.</p>
                        @else
                            <form method="POST" action="{{ route('classroom.quizzes.start', [$course, $quiz]) }}">
                                @csrf
                                <button type="submit" class="btn btn-accent"><i class="bi bi-play-fill me-1"></i>{{ $history->isEmpty() ? 'Start the quiz' : 'Try again' }}</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($history->isNotEmpty())
                    <div class="card">
                        <div class="card-header"><h2 class="card-title h6 mb-0">Your attempts</h2></div>
                        <div class="list-group list-group-flush">
                            @foreach ($history as $attempt)
                                <a href="{{ route('classroom.quizzes.show', [$course, $quiz, 'attempt' => $attempt->id]) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3">
                                    <span class="me-auto small"><x-local-time :at="$attempt->submitted_at" /></span>
                                    <strong>{{ $attempt->percent }}%</strong>
                                    <span class="badge {{ $attempt->passed ? 'bg-label-success' : 'bg-label-danger' }}">{{ $attempt->passed ? 'Passed' : 'Not passed' }}</span>
                                    <span class="small">Review <i class="bi bi-chevron-right"></i></span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif

            <div class="mt-4">
                <a href="{{ route('classroom.show', $course) }}" class="small"><i class="bi bi-arrow-left me-1"></i>Back to the classroom</a>
            </div>
        </div>
    </section>

    @if ($open)
        @push('scripts')
            <script>
                document.addEventListener('alpine:init', () => {
                    // Keeps answers in this browser while the quiz is open, and counts down a timed quiz.
                    Alpine.data('quizTaking', ({ key, deadline }) => ({
                        remaining: '',
                        init() {
                            const saved = JSON.parse(localStorage.getItem(key) || '[]');
                            this.$el.querySelectorAll('input[name^="answers"]').forEach((input) => {
                                input.checked = saved.includes(input.name + '=' + input.value);
                            });
                            this.$el.addEventListener('change', () => this.save());
                            this.$el.addEventListener('submit', () => setTimeout(() => localStorage.removeItem(key), 0));

                            if (deadline) {
                                const end = new Date(deadline).getTime();
                                const tick = () => {
                                    const seconds = Math.max(0, Math.round((end - Date.now()) / 1000));
                                    this.remaining = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
                                    if (seconds === 0) {
                                        clearInterval(timer);
                                        localStorage.removeItem(key);
                                        HTMLFormElement.prototype.submit.call(this.$el);
                                    }
                                };
                                const timer = setInterval(tick, 1000);
                                tick();
                            }
                        },
                        save() {
                            const chosen = [...this.$el.querySelectorAll('input[name^="answers"]:checked')].map((input) => input.name + '=' + input.value);
                            localStorage.setItem(key, JSON.stringify(chosen));
                        },
                    }));
                });
            </script>
        @endpush
    @endif
@endsection
