@extends('layouts.app')

@section('title', 'Feedback · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container-fluid site-container classroom-page">
            @unless ($isLink)
                <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Feedback']]" />
            @endunless
            <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                <div class="me-auto">
                    <h1 class="h3 mb-1"><i class="bi bi-chat-heart me-2"></i>Course feedback</h1>
                    <div class="text-secondary">{{ $course->title }} &middot; {{ $course->instructor->name }}</div>
                </div>
                @unless ($isLink)
                    @include('courses.partials.classroom-pages', ['current' => 'feedback'])
                @endunless
            </div>

            <div class="feedback-page">
                @if ($state === 'sent')
                    <div class="card" data-feedback-sent>
                        <div class="card-body text-center py-5">
                            <i class="bi bi-check-circle-fill text-success display-6 d-block mb-3"></i>
                            <h2 class="h5">You have sent your feedback</h2>
                            <p class="text-secondary mb-0">Thank you. Each student answers once, and answers can't be changed later.</p>
                        </div>
                    </div>
                @elseif ($state === 'closed')
                    <div class="alert alert-info" data-feedback-closed>Feedback for this course is not open right now.</div>
                @else
                    @if ($state === 'preview')
                        <div class="alert alert-warning" data-feedback-preview><i class="bi bi-eye me-1"></i>This is what students see. Only students can send it.
                            @can('manage', $course)<a href="{{ route('instructor.courses.feedback', $course) }}">See the results</a>@endcan
                        </div>
                    @endif
                    <div class="alert alert-info">
                        <i class="bi bi-shield-lock me-1"></i><strong>Please be honest.</strong>
                        The instructor's results show the answers without names. Only the admins of Muallam can look up who sent an answer.
                    </div>
                    @if ($errors->any())
                        <div class="alert alert-danger">Your feedback isn't sent yet. Please check the answers marked in red.</div>
                    @endif

                    <form method="POST" action="{{ $action }}" data-feedback-form>
                        @csrf
                        <fieldset class="card mb-3" x-data="{ rating: {{ (int) old('answers.overall') }}, hover: 0 }">
                            <div class="card-body">
                                <legend class="h6">Overall, how was this course? <span class="text-danger" title="Required">*</span></legend>
                                <div class="star-input" @mouseleave="hover = 0">
                                    @for ($star = 1; $star <= 5; $star++)
                                        <label class="star-input-option" @mouseenter="hover = {{ $star }}">
                                            <input type="radio" name="answers[overall]" value="{{ $star }}" class="visually-hidden" required x-model.number="rating" @checked((int) old('answers.overall') === $star)>
                                            <i class="bi" :class="(hover || rating) >= {{ $star }} ? 'bi-star-fill' : 'bi-star'" aria-hidden="true"></i>
                                            <span class="visually-hidden">{{ $star }} {{ \Illuminate\Support\Str::plural('star', $star) }}</span>
                                        </label>
                                    @endfor
                                </div>
                                <div class="field-error">{{ $errors->first('answers.overall') ?: $errors->first('answers') }}</div>
                            </div>
                        </fieldset>

                        <p class="small text-secondary">Rate each statement from <strong>1 (strongly disagree)</strong> to <strong>5 (strongly agree)</strong>. Skip or choose "N/A" for anything that doesn't apply.</p>

                        @foreach (\App\Services\Course\FeedbackQuestions::RATINGS as $part => $statements)
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h2 class="h6 mb-0">{{ $part }}</h2>
                                    @foreach ($statements as $key => $statement)
                                        <fieldset class="feedback-statement">
                                            <legend>{{ $statement }}</legend>
                                            <div class="feedback-scale">
                                                @foreach ([1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5', '' => 'N/A'] as $value => $label)
                                                    <input type="radio" class="btn-check" name="answers[{{ $key }}]" id="{{ $key }}-{{ $value ?: 'na' }}" value="{{ $value }}" autocomplete="off"
                                                           @checked($value !== '' && (string) old("answers.{$key}") === (string) $value)>
                                                    <label class="btn btn-sm {{ $value === '' ? 'btn-outline-secondary' : 'btn-outline-accent' }}" for="{{ $key }}-{{ $value ?: 'na' }}">{{ $label }}</label>
                                                @endforeach
                                            </div>
                                            <div class="field-error">{{ $errors->first("answers.{$key}") }}</div>
                                        </fieldset>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach

                        <div class="card mb-3">
                            <div class="card-body">
                                <h2 class="h6 mb-0">Speed and workload</h2>
                                @foreach (\App\Services\Course\FeedbackQuestions::CHOICES as $key => $question)
                                    <fieldset class="feedback-statement">
                                        <legend>{{ $question['label'] }}</legend>
                                        <div class="feedback-scale">
                                            @foreach ($question['options'] as $value => $label)
                                                <input type="radio" class="btn-check" name="answers[{{ $key }}]" id="{{ $key }}-{{ $value }}" value="{{ $value }}" autocomplete="off" @checked(old("answers.{$key}") === $value)>
                                                <label class="btn btn-sm btn-outline-accent" for="{{ $key }}-{{ $value }}">{{ $label }}</label>
                                            @endforeach
                                        </div>
                                        <div class="field-error">{{ $errors->first("answers.{$key}") }}</div>
                                    </fieldset>
                                @endforeach
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-body">
                                <h2 class="h6">In your own words <span class="fw-normal text-secondary">(optional)</span></h2>
                                @foreach (\App\Services\Course\FeedbackQuestions::TEXTS as $key => $label)
                                    <div class="mb-3">
                                        <label for="feedback-{{ $key }}" class="form-label">{{ $label }}</label>
                                        <textarea id="feedback-{{ $key }}" name="answers[{{ $key }}]" rows="2" maxlength="{{ \App\Services\Course\FeedbackQuestions::TEXT_MAX }}"
                                                  @class(['form-control', 'is-invalid' => $errors->has("answers.{$key}")])>{{ old("answers.{$key}") }}</textarea>
                                        <div class="field-error">{{ $errors->first("answers.{$key}") }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <button type="submit" class="btn btn-accent" @disabled($state === 'preview')><i class="bi bi-send me-1"></i>Send feedback</button>
                            <span class="small text-secondary">You can send it once, and it can't be changed later.</span>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </section>
@endsection
