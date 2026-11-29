{{-- The enrol button and its states on the course page. Expects $course, $enrollment (the viewer's, or null), $canManage. --}}
@php
    $status = $enrollment?->status;
    $user = auth()->user();
@endphp

<div data-enrol-box>
    @if ($canManage)
        <a href="{{ route('classroom.show', $course) }}" class="btn btn-accent w-100"><i class="bi bi-door-open me-1"></i>Open the classroom</a>
        <a href="{{ route('instructor.courses.students', $course) }}" class="btn btn-outline-secondary w-100 mt-2"><i class="bi bi-people me-1"></i>Students</a>
        <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-outline-secondary w-100 mt-2"><i class="bi bi-pencil me-1"></i>Edit course</a>
    @elseif ($status === \App\Enums\Course\EnrollmentStatus::Approved)
        <div class="small text-success fw-semibold mb-2"><i class="bi bi-check-circle me-1"></i>You're enrolled</div>
        <a href="{{ route('classroom.show', $course) }}" class="btn btn-accent w-100"><i class="bi bi-door-open me-1"></i>Go to the classroom</a>
    @elseif ($status === \App\Enums\Course\EnrollmentStatus::Pending)
        <div class="alert alert-info small mb-2"><i class="bi bi-hourglass-split me-1"></i>Your request was sent. The instructor will approve it after checking your payment.</div>
        @if ($course->payment_instructions)
            <div class="payment-instructions small mb-2" data-payment-instructions>
                <div class="fw-semibold mb-1">How to pay {{ $course->priceLabel() }}</div>
                {!! nl2br(e($course->payment_instructions)) !!}
            </div>
        @endif
        <form method="POST" action="{{ route('courses.leave', $course) }}" onsubmit="return confirm('Withdraw your request?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-link btn-sm text-secondary px-0">Withdraw my request</button>
        </form>
    @elseif ($user === null && $course->status === \App\Enums\Course\CourseStatus::Enrolling)
        <a href="{{ route('login') }}" class="btn btn-accent w-100">Sign in to enrol</a>
        <div class="small text-secondary mt-2 text-center">New here? <a href="{{ route('register') }}">Create an account</a></div>
    @elseif ($user?->can('enroll', $course))
        @if ($status === \App\Enums\Course\EnrollmentStatus::Rejected && $enrollment->note)
            <div class="alert alert-warning small mb-2">Your last request was not accepted: {{ $enrollment->note }}</div>
        @endif
        @if ($course->is_free)
            <form method="POST" action="{{ route('courses.enroll', $course) }}">
                @csrf
                <button type="submit" class="btn btn-accent w-100"><i class="bi bi-mortarboard me-1"></i>Enrol for free</button>
            </form>
        @else
            <form method="POST" action="{{ route('courses.enroll', $course) }}" enctype="multipart/form-data" class="enrol-request" x-data="{ open: @js($errors->hasAny(['payment_reference', 'payment_proof'])) }">
                @csrf
                <button type="button" class="btn btn-accent w-100" x-show="!open" @click="open = true">Request to join</button>
                <div x-show="open" x-cloak>
                    @if ($course->payment_instructions)
                        <div class="payment-instructions small mb-2" data-payment-instructions>
                            <div class="fw-semibold mb-1">How to pay {{ $course->priceLabel() }}</div>
                            {!! nl2br(e($course->payment_instructions)) !!}
                        </div>
                        <p class="small text-secondary mb-2">Then tell the instructor how you paid. They approve your place once the payment arrives.</p>
                    @else
                        <p class="small text-secondary mb-2">
                            Pay {{ $course->priceLabel() }} to the instructor as described in the course details, then tell them how you paid.
                            They approve your place once the payment arrives.
                        </p>
                    @endif
                    <label for="payment_reference" class="form-label small fw-semibold mb-1">Payment reference <span class="text-secondary fw-normal">(optional)</span></label>
                    <input type="text" id="payment_reference" name="payment_reference" maxlength="255" value="{{ old('payment_reference') }}"
                           @class(['form-control form-control-sm mb-2', 'is-invalid' => $errors->has('payment_reference')]) placeholder="e.g. transaction ID or sender name">
                    <label for="payment_proof" class="form-label small fw-semibold mb-1">Receipt <span class="text-secondary fw-normal">(optional, image or PDF)</span></label>
                    <input type="file" id="payment_proof" name="payment_proof" accept="image/jpeg,image/png,image/webp,application/pdf"
                           @class(['form-control form-control-sm', 'is-invalid' => $errors->has('payment_proof')])>
                    <div class="field-error">{{ $errors->first('payment_reference') ?: $errors->first('payment_proof') }}</div>
                    <button type="submit" class="btn btn-accent w-100 mt-3">Send my request</button>
                </div>
            </form>
        @endif
    @elseif ($course->status === \App\Enums\Course\CourseStatus::Enrolling && $course->isFull())
        <button type="button" class="btn btn-secondary w-100" disabled>The course is full</button>
    @else
        <button type="button" class="btn btn-secondary w-100" disabled>Enrolment is closed</button>
    @endif
</div>
