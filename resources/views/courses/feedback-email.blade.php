@extends('layouts.app')

@section('title', 'Feedback · '.$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section">
        <div class="container-fluid site-container classroom-page">
            <h1 class="h3 mb-1"><i class="bi bi-chat-heart me-2"></i>Course feedback</h1>
            <div class="text-secondary mb-4">{{ $course->title }} &middot; {{ $course->instructor->name }}</div>

            <div class="feedback-page">
                @if (! $isOpen)
                    <div class="alert alert-info" data-feedback-closed>Feedback for this course is not open right now.</div>
                @else
                    <div class="card">
                        <div class="card-body">
                            <p>Enter your {{ $course->feedback_email_domain ? 'university' : '' }} email and we'll send you a personal link to the form. This makes sure that only students of this class answer, and each only once.</p>
                            <form method="POST" action="{{ route('feedback.email', $course->feedback_token) }}" data-feedback-email>
                                @csrf
                                <label for="feedback-email" class="form-label fw-semibold">Your email</label>
                                <input type="email" id="feedback-email" name="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email"
                                       placeholder="{{ $course->feedback_email_domain ? 'you@'.$course->feedback_email_domain : 'you@example.com' }}"
                                       @class(['form-control', 'is-invalid' => $errors->has('email')])>
                                <div class="field-error">{{ $errors->first('email') }}</div>
                                <button type="submit" class="btn btn-accent mt-2"><i class="bi bi-envelope me-1"></i>Email me the link</button>
                            </form>
                            <p class="small text-secondary mt-3 mb-0">The instructor's results show the answers without names. Only the admins of Muallam can look up who sent an answer.
                                @guest Have a Muallam account in this course? <a href="{{ route('login') }}">Sign in</a> and answer in the classroom.@endguest</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection
