{{--
    "Join your class" for a member whose email matches a course they haven't joined. Expects $suggestedCourses
    (SuggestedCourses::for()). Before the email is verified the course isn't named: the address may be someone else's.
--}}
@if ($suggestedCourses->isNotEmpty())
    @php
        $suggestion = $suggestedCourses->first();
        $suggestedCourse = $suggestion['course'];
    @endphp
    <div class="card mb-4 border-primary" data-suggested-course>
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            @if (! auth()->user()->hasVerifiedEmail())
                <div style="flex: 1 1 16rem">
                    <div class="fw-semibold"><i class="bi bi-mortarboard me-1"></i>Your class may be waiting for you</div>
                    <div class="small text-secondary">Open the link we sent to {{ auth()->user()->email }} to verify your email. It takes you to your class, where you can enrol.</div>
                </div>
                <a href="{{ route('verification.notice') }}" class="btn btn-accent">Verify my email</a>
            @else
                <div style="flex: 1 1 16rem">
                    <div class="small text-secondary">{{ $suggestion['onRoster'] ? "You're on the class list, but you haven't joined yet" : 'Open to students with your university email' }}</div>
                    <div class="fw-semibold fs-5">{{ $suggestedCourse->title }}</div>
                    <div class="small text-secondary">{{ $suggestedCourse->instructor->name }}@if ($suggestedCourse->classDetailsLabel()) &middot; {{ $suggestedCourse->classDetailsLabel() }}@endif</div>
                </div>
                <a href="{{ $suggestion['url'] }}" class="btn btn-accent"><i class="bi bi-mortarboard me-1"></i>{{ $suggestedCourse->is_free ? 'Enrol for free' : 'Go to the course' }}</a>
                @if ($suggestedCourses->count() > 1)
                    <div class="small w-100 border-top pt-2">
                        <span class="text-secondary">Not this one?</span>
                        @foreach ($suggestedCourses->skip(1) as $other)
                            <a href="{{ $other['url'] }}" class="me-3">{{ $other['course']->title }}@if ($other['course']->class_section) ({{ $other['course']->class_section }})@endif</a>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </div>
@endif
