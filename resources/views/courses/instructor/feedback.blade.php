@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    <a href="{{ route('classroom.feedback', $course) }}" class="btn btn-link text-secondary"><i class="bi bi-eye me-1"></i>See the form</a>
    <a href="{{ route('instructor.courses.index') }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-arrow-left me-1"></i>Back to my courses</a>
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    @php
        $minimum = \App\Services\Course\FeedbackCollector::MINIMUM_ANSWERS;
        $isOpen = $course->feedback_open && $course->isListed();
        $link = $course->feedback_token ? route('feedback.show', $course->feedback_token) : null;
    @endphp

    <p class="text-secondary mb-4">
        Ask your students about the course, your teaching, the materials and the marks. You see the answers without names;
        students are told that only the site's admins can look up who sent them.
    </p>

    <div class="card mb-4" data-feedback-settings x-data="{ copied: false }">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Feedback form <span class="badge {{ $isOpen ? 'bg-label-success' : 'bg-label-secondary' }} ms-1">{{ $isOpen ? 'Open' : 'Closed' }}</span></h3>
            @if ($canEdit && $isOpen)
                <form method="POST" action="{{ route('instructor.courses.feedback.close', $course) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-lock me-1"></i>Close feedback</button>
                </form>
            @endif
        </div>
        <div class="card-body">
            @if ($isOpen)
                <p class="mb-2"><strong>Enrolled students</strong> see "Give feedback" in the classroom and on their dashboard. Each can answer once.</p>
                @if ($isLinkOpen)
                    <p class="mb-2"><strong>Students without a Muallam account</strong> can use this link. They enter their university email, get a personal link by email, and each can answer once:</p>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <code class="text-break" data-feedback-link>{{ $link }}</code>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="copyText(@js($link)); copied = true; setTimeout(() => copied = false, 1500)">
                            <i class="bi" :class="copied ? 'bi-check2' : 'bi-clipboard'"></i> <span x-text="copied ? 'Copied' : 'Copy link'">Copy link</span>
                        </button>
                    </div>
                @else
                    <div class="alert alert-warning mb-0" data-feedback-link-off>To let students without a Muallam account answer too, set a university email domain or choose "Only students on the roster" below.</div>
                @endif
                @if ($canEdit)
                    <form method="POST" action="{{ route('instructor.courses.feedback.settings', $course) }}" class="border-top mt-4 pt-3">
                        @csrf
                        @method('PUT')
                        @include('courses.instructor.partials.feedback-settings')
                        <button type="submit" class="btn btn-sm btn-outline-accent mt-3">Save</button>
                    </form>
                @endif
            @elseif (! $course->isListed())
                <p class="text-secondary mb-0">You can open feedback once the course is approved and listed.</p>
            @elseif ($canEdit)
                <form method="POST" action="{{ route('instructor.courses.feedback.open', $course) }}">
                    @csrf
                    <p>Open the form to let your students answer. You also get a link for students who haven't signed up on Muallam. A good time is the end of the course.</p>
                    @include('courses.instructor.partials.feedback-settings')
                    <div class="form-check form-switch my-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="notify_students" name="notify_students" value="1" checked>
                        <label class="form-check-label" for="notify_students">Notify my enrolled students</label>
                    </div>
                    <button type="submit" class="btn btn-accent"><i class="bi bi-unlock me-1"></i>Open feedback</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card" data-feedback-results>
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title mb-0 me-auto">Results</h3>
            <span class="small text-secondary" data-feedback-count>{{ $answersCount - $linkAnswersCount }} of {{ $studentsCount }} enrolled students &middot; {{ $linkAnswersCount }} through the link</span>
        </div>
        @if ($summary === null)
            <div class="card-body text-secondary">
                {{ $answersCount === 0 ? 'No answers yet.' : trans_choice('{1} 1 answer so far.|[2,*] :count answers so far.', $answersCount) }}
                Results show once at least {{ $minimum }} students have answered, so it isn't easy to guess who wrote what.
            </div>
        @else
            <div class="card-body">
                <div class="d-flex align-items-baseline gap-2 mb-4" data-feedback-overall>
                    <span class="display-6 fw-semibold">{{ number_format($summary['overall']['average'], 1) }}</span>
                    <i class="bi bi-star-fill star-rating-stars" aria-hidden="true"></i>
                    <span class="text-secondary">out of 5 overall, from {{ $answersCount }} answers</span>
                </div>

                @foreach ($summary['ratings'] as $part => $statements)
                    <h4 class="h6 mt-4">{{ $part }}</h4>
                    @foreach ($statements as $statement)
                        <div class="feedback-result">
                            <div class="feedback-result-label">{{ $statement['label'] }}</div>
                            @if ($statement['average'] === null)
                                <span class="small text-secondary">No answers</span>
                            @else
                                @php
                                    $tone = $statement['average'] >= 4 ? 'success' : ($statement['average'] >= 3 ? 'warning' : 'danger');
                                    $spread = collect($statement['spread'])->map(fn ($count, $score) => "{$score}: {$count}")->implode(', ');
                                @endphp
                                <div class="progress" role="progressbar" aria-label="{{ $statement['label'] }}" aria-valuenow="{{ $statement['average'] }}" aria-valuemin="0" aria-valuemax="5"
                                     title="Answers by score: {{ $spread }}">
                                    <div class="progress-bar bg-{{ $tone }}" style="width: {{ $statement['average'] * 20 }}%"></div>
                                </div>
                                <div class="text-nowrap small"><strong>{{ number_format($statement['average'], 1) }}</strong> <span class="text-secondary">({{ $statement['count'] }})</span></div>
                            @endif
                        </div>
                    @endforeach
                @endforeach

                <h4 class="h6 mt-4">Speed and workload</h4>
                @foreach ($summary['choices'] as $choice)
                    <div class="mb-2">
                        {{ $choice['label'] }}
                        @foreach ($choice['options'] as $label => $count)
                            <span class="badge bg-label-{{ $label === 'About right' ? 'success' : 'secondary' }} ms-1">{{ $label }}: {{ $count }}</span>
                        @endforeach
                    </div>
                @endforeach

                <h4 class="h6 mt-4">In their own words</h4>
                @foreach ($summary['texts'] as $text)
                    <details class="mb-2" @if ($text['answers'] !== []) open @endif>
                        <summary class="fw-semibold">{{ $text['label'] }} <span class="badge bg-label-secondary ms-1">{{ count($text['answers']) }}</span></summary>
                        @forelse ($text['answers'] as $answer)
                            <blockquote class="feedback-quote">{!! nl2br(e($answer)) !!}</blockquote>
                        @empty
                            <p class="small text-secondary mt-1 mb-0">Nothing written.</p>
                        @endforelse
                    </details>
                @endforeach
                <p class="small text-secondary mb-0 mt-3">Ratings run from 1 (strongly disagree) to 5 (strongly agree); the number of answers is in brackets. Comments are in random order.</p>
            </div>
        @endif
    </div>
@endsection
