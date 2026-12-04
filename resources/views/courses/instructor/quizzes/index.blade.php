@extends('layouts.member')

@section('title', $course->title)

@section('page_actions')
    @if ($canEdit)
        <a href="{{ route('instructor.courses.quizzes.create', $course) }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New quiz</a>
    @endif
@endsection

@section('member_content')
    @include('courses.instructor.partials.tabs', ['course' => $course])

    <p class="text-secondary mb-4">
        Multiple-choice quizzes at the end of a section, and one final quiz. Students pass with {{ $course->pass_mark }}%
        (change it in <a href="{{ route('instructor.courses.edit', $course) }}#quizzes">Details</a>). Required quizzes count towards finishing the course.
    </p>

    @php
        $groups = $course->sections->map(fn ($section) => ['title' => $section->title, 'section' => $section, 'quizzes' => $quizzes->where('course_section_id', $section->id)])
            ->push(['title' => 'Final quiz', 'section' => null, 'quizzes' => $quizzes->whereNull('course_section_id')]);
    @endphp

    @foreach ($groups as $group)
        <div class="card mb-3" @if ($group['section'] === null) id="final-quiz" @endif>
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h3 class="card-title mb-0">
                    @if ($group['section'] === null)<i class="bi bi-flag me-1"></i>@endif{{ $group['title'] }}
                </h3>
                @if ($canEdit && ($group['section'] !== null || $group['quizzes']->isEmpty()))
                    <a href="{{ route('instructor.courses.quizzes.create', [$course, 'section' => $group['section']?->id]) }}" class="btn btn-sm btn-outline-accent">
                        <i class="bi bi-plus-lg me-1"></i>{{ $group['section'] === null ? 'Add the final quiz' : 'Add a quiz' }}
                    </a>
                @endif
            </div>
            @if ($group['quizzes']->isEmpty())
                <div class="card-body small text-secondary">
                    {{ $group['section'] === null ? 'No final quiz. It is taken at the end of the course.' : 'No quiz for this section.' }}
                </div>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($group['quizzes'] as $quiz)
                        <div class="list-group-item px-4 py-3 d-flex flex-wrap align-items-center gap-3" data-quiz="{{ $quiz->id }}">
                            <div class="me-auto" style="min-width: 0;">
                                <a href="{{ route('instructor.courses.quizzes.edit', [$course, $quiz]) }}" class="fw-semibold">{{ $quiz->title }}</a>
                                <div class="small text-secondary">
                                    {{ $quiz->questions_count }} {{ \Illuminate\Support\Str::plural('question', $quiz->questions_count) }}
                                    @if ($quiz->time_limit_minutes) &middot; {{ $quiz->time_limit_minutes }} min @endif
                                    @if ($quiz->max_attempts) &middot; {{ $quiz->max_attempts }} {{ \Illuminate\Support\Str::plural('attempt', $quiz->max_attempts) }} @endif
                                    &middot; {{ $quiz->submitted_count }} taken
                                </div>
                            </div>
                            <span class="badge {{ $quiz->is_required ? 'bg-label-primary' : 'bg-label-secondary' }}">{{ $quiz->is_required ? 'Required' : 'Optional' }}</span>
                            <span class="badge {{ $quiz->is_published ? 'bg-label-success' : 'bg-label-warning' }}">{{ $quiz->is_published ? 'Published' : 'Draft' }}</span>
                            <a href="{{ route('instructor.courses.quizzes.results', [$course, $quiz]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart me-1"></i>Results</a>
                            <a href="{{ route('instructor.courses.quizzes.edit', [$course, $quiz]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>{{ $canEdit ? 'Edit' : 'Open' }}</a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
@endsection
