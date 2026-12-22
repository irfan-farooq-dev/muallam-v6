@extends('layouts.app')

@section('title', 'Join the course')
@section('robots', 'noindex, nofollow')

{{-- Shown (as a 403) when a member opens a classroom page of a course they aren't in; see bootstrap/app.php. --}}
@section('content')
    <section class="section classroom">
        <div class="container site-container" style="max-width: 560px;">
            <div class="card" data-not-joined>
                <div class="card-body p-4">
                    @if ($status === \App\Enums\Course\EnrollmentStatus::Pending)
                        <h1 class="h4 mb-3"><i class="bi bi-hourglass-split me-2"></i>Your request is waiting</h1>
                        <p class="mb-0">Your instructor still has to approve your request to join “{{ $course->title }}”. You'll get a notification.</p>
                    @elseif ($status === \App\Enums\Course\EnrollmentStatus::Dropped)
                        <h1 class="h4 mb-3"><i class="bi bi-person-dash me-2"></i>You're not in this class any more</h1>
                        <p>You left “{{ $course->title }}” or were taken out of it. Ask your instructor if this is a mistake.</p>
                        <a href="{{ route('courses.show', $course) }}" class="btn btn-outline-accent">Course page</a>
                    @else
                        <h1 class="h4 mb-3"><i class="bi bi-door-closed me-2"></i>You haven't joined this course yet</h1>
                        @if ($isInvited)
                            <p class="fw-semibold">{{ $course->title }}</p>
                        @endif
                        @if (! $canEnroll)
                            <p class="mb-0">It isn't taking new students right now. Ask your instructor to add you.</p>
                        @elseif ($joinBlocked !== null)
                            <div class="alert alert-warning mb-0">{{ $joinBlocked }}</div>
                        @elseif ($course->is_free && $course->isInviteOnly())
                            <p>The classroom, schedule and attendance open once you join. Enter the join code from your instructor.</p>
                            @error('join')
                                <div class="alert alert-warning small">{{ $message }}</div>
                            @enderror
                            <form method="POST" action="{{ route('courses.enroll', $course) }}">
                                @csrf
                                <label for="join_code" class="form-label fw-semibold">Join code</label>
                                <input type="text" id="join_code" name="join_code" maxlength="20" value="{{ old('join_code', $joinCode) }}" autocomplete="off" required
                                       @class(['form-control join-code-input', 'is-invalid' => $errors->has('join_code')])>
                                <div class="field-error">{{ $errors->first('join_code') }}</div>
                                <button type="submit" class="btn btn-accent w-100 mt-3"><i class="bi bi-mortarboard me-1"></i>Join the course</button>
                            </form>
                        @elseif ($isInvited)
                            <p>The classroom opens once you join.</p>
                            <a href="{{ route('courses.show', $course) }}" class="btn btn-accent w-100">Go to the course page</a>
                        @else
                            <p class="mb-0">Open the join link from your instructor.</p>
                        @endif
                    @endif

                    <div class="border-top mt-4 pt-3 small text-secondary">
                        You're signed in as <strong>{{ auth()->user()->email }}</strong>. Joined with another account?
                        <form method="POST" action="{{ route('logout') }}" class="d-inline">
                            @csrf
                            <button type="submit" class="btn btn-link btn-sm p-0 align-baseline">Sign out</button>
                        </form>
                        and sign in with that one.
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
