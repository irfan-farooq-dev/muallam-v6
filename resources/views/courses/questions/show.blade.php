@extends('layouts.app')

@section('title', $question->title.' · Q&A')
@section('robots', 'noindex, nofollow')

@section('content')
    @php
        $replyErrors = $errors->getBag('reply');
        $me = auth()->user();
        $instructorId = $course->instructor_id;
    @endphp
    <section class="section classroom">
        <div class="container site-container" style="max-width: 900px;">
            <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('classroom.show', $course)], ['Q&A', route('classroom.questions.index', $course)], [$question->title]]" />

            <article class="card mb-4" data-question="{{ $question->id }}">
                <div class="card-body p-4">
                    <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                        <h1 class="h4 mb-0 me-auto text-break">{{ $question->title }}</h1>
                        @if ($question->isAnswered())
                            <span class="badge bg-label-success"><i class="bi bi-check2 me-1"></i>Answered</span>
                        @else
                            <span class="badge bg-label-warning">Unanswered</span>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 small text-secondary mb-3">
                        <x-user-avatar :user="$question->user" :size="24" />
                        <span>{{ $question->user->name }}</span>
                        <span>&middot; <x-local-time :at="$question->created_at" /></span>
                        @if ($question->lecture)
                            <span>&middot; about <a href="{{ route('classroom.show', [$course, $question->lecture]) }}">{{ $question->lecture->title }}</a></span>
                        @endif
                    </div>
                    <div class="text-break">{!! nl2br(e($question->body)) !!}</div>
                    @if ($question->user_id === $me->id || $canManage)
                        <form method="POST" action="{{ route('classroom.questions.destroy', [$course, $question]) }}" class="mt-3" data-confirm="Delete this question and its replies?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-trash me-1"></i>Delete the question</button>
                        </form>
                    @endif
                </div>
            </article>

            <h2 class="h6 mb-3">{{ $question->replies->count() }} {{ \Illuminate\Support\Str::plural('reply', $question->replies->count()) }}</h2>
            @foreach ($question->replies as $reply)
                @php($fromInstructor = $reply->user_id === $instructorId)
                <div @class(['card mb-3', 'border-success' => $fromInstructor]) id="reply-{{ $reply->id }}" data-reply="{{ $reply->id }}">
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-center gap-2 small mb-2">
                            <x-user-avatar :user="$reply->user" :size="24" />
                            <span class="fw-semibold">{{ $reply->user->name }}</span>
                            @if ($fromInstructor)
                                <span class="badge bg-label-success">Instructor</span>
                            @endif
                            <span class="text-secondary">&middot; <x-local-time :at="$reply->created_at" relative /></span>
                            @if ($reply->user_id === $me->id || $canManage)
                                <form method="POST" action="{{ route('classroom.questions.replies.destroy', [$course, $question, $reply]) }}" class="ms-auto" data-confirm="Delete this reply?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-link text-danger p-0"><i class="bi bi-trash"></i><span class="visually-hidden">Delete reply</span></button>
                                </form>
                            @endif
                        </div>
                        <div class="text-break">{!! nl2br(e($reply->body)) !!}</div>
                    </div>
                </div>
            @endforeach

            <form method="POST" action="{{ route('classroom.questions.reply', [$course, $question]) }}" class="card" id="reply-form">
                @csrf
                <div class="card-body">
                    <label for="reply-body" class="form-label fw-semibold">{{ $canManage ? 'Your answer' : 'Your reply' }}</label>
                    <textarea id="reply-body" name="body" rows="4" maxlength="{{ \App\Models\Course\CourseQuestionReply::BODY_MAX }}" required
                              @class(['form-control', 'is-invalid' => $replyErrors->has('body')])>{{ old('body') }}</textarea>
                    <div class="field-error">{{ $replyErrors->first('body') }}</div>
                    <button type="submit" class="btn btn-accent mt-2">Post</button>
                </div>
            </form>

            <div class="mt-4">
                <a href="{{ route('classroom.questions.index', $course) }}" class="small"><i class="bi bi-arrow-left me-1"></i>All questions</a>
            </div>
        </div>
    </section>
@endsection
