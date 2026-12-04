@extends('layouts.app')

@section('title', 'Q&A · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    @php($questionErrors = $errors->getBag('question'))
    <section class="section classroom">
        <div class="container site-container" style="max-width: 900px;">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Q&A']]" />

            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                <h1 class="h3 mb-0 me-auto"><i class="bi bi-chat-square-text me-2"></i>Questions and answers</h1>
                <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-door-open me-1"></i>Classroom</a>
            </div>
            <p class="text-secondary">
                Ask {{ $course->instructor->name }} about the course. Everyone in the course can read questions and reply, so look for yours first.
            </p>

            @unless ($canManage)
                <div class="card mb-4" x-data="{ open: @js($questionErrors->any() || $aboutLecture !== null) }" id="ask">
                    <div class="card-body">
                        <button type="button" class="btn btn-accent" x-show="!open" @click="open = true"><i class="bi bi-question-circle me-1"></i>Ask a question</button>
                        <form method="POST" action="{{ route('classroom.questions.store', $course) }}" x-show="open" x-cloak>
                            @csrf
                            <div class="mb-3">
                                <label for="question-title" class="form-label fw-semibold">Your question</label>
                                <input type="text" id="question-title" name="title" maxlength="{{ \App\Models\Course\CourseQuestion::TITLE_MAX }}" required value="{{ old('title') }}"
                                       placeholder="e.g. Why does my LEFT JOIN return duplicate rows?" @class(['form-control', 'is-invalid' => $questionErrors->has('title')])>
                                <div class="field-error">{{ $questionErrors->first('title') }}</div>
                            </div>
                            <div class="mb-3">
                                <label for="question-body" class="form-label fw-semibold">Details</label>
                                <textarea id="question-body" name="body" rows="5" maxlength="{{ \App\Models\Course\CourseQuestion::BODY_MAX }}" required
                                          placeholder="What you tried, what happened, and what you expected." @class(['form-control', 'is-invalid' => $questionErrors->has('body')])>{{ old('body') }}</textarea>
                                <div class="field-error">{{ $questionErrors->first('body') }}</div>
                            </div>
                            @if ($lectures->isNotEmpty())
                                <div class="mb-3">
                                    <label for="question-lecture" class="form-label fw-semibold">About a lesson <span class="text-secondary fw-normal">(optional)</span></label>
                                    <select id="question-lecture" name="course_lecture_id" class="form-select">
                                        <option value="">The whole course</option>
                                        @foreach ($lectures as $lectureOption)
                                            <option value="{{ $lectureOption->id }}" @selected((int) old('course_lecture_id', $aboutLecture) === $lectureOption->id)>{{ $lectureOption->title }}</option>
                                        @endforeach
                                    </select>
                                    <div class="field-error">{{ $questionErrors->first('course_lecture_id') }}</div>
                                </div>
                            @endif
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-accent">Post the question</button>
                                <button type="button" class="btn btn-link text-secondary" @click="open = false">Cancel</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endunless

            <ul class="nav nav-pills post-filters mb-3" aria-label="Show questions">
                @foreach (['all' => 'All', 'unanswered' => 'Unanswered ('.$unansweredCount.')', 'mine' => 'Mine'] as $key => $label)
                    @continue($key === 'mine' && $canManage)
                    <li class="nav-item">
                        <a href="{{ route('classroom.questions.index', [$course, 'show' => $key === 'all' ? null : $key]) }}" @class(['nav-link', 'active' => $filter === $key])>{{ $label }}</a>
                    </li>
                @endforeach
            </ul>

            <div class="card">
                @if ($questions->isEmpty())
                    <div class="card-body text-secondary">No questions {{ $filter === 'all' ? 'yet' : 'here' }}.</div>
                @else
                    <div class="list-group list-group-flush">
                        @foreach ($questions as $item)
                            <a href="{{ route('classroom.questions.show', [$course, $item]) }}" class="list-group-item list-group-item-action px-4 py-3 d-flex gap-3" data-question="{{ $item->id }}">
                                <x-user-avatar :user="$item->user" :size="36" />
                                <div class="me-auto" style="min-width: 0;">
                                    <div class="fw-semibold text-break">{{ $item->title }}</div>
                                    <div class="small text-secondary">
                                        {{ $item->user->name }} &middot; <x-local-time :at="$item->created_at" relative />
                                        @if ($item->lecture)
                                            &middot; <i class="bi bi-play-circle"></i> {{ $item->lecture->title }}
                                        @endif
                                    </div>
                                </div>
                                <div class="text-end small text-nowrap">
                                    @if ($item->isAnswered())
                                        <span class="badge bg-label-success"><i class="bi bi-check2 me-1"></i>Answered</span>
                                    @else
                                        <span class="badge bg-label-warning">Unanswered</span>
                                    @endif
                                    <div class="text-secondary mt-1"><i class="bi bi-chat me-1"></i>{{ $item->replies_count }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="mt-3">{{ $questions->links() }}</div>
        </div>
    </section>
@endsection
