@extends('layouts.member')

@section('title', 'Dashboard')

@section('page_actions')
    @if (Route::has('posts.create'))
        <a href="{{ route('posts.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New post</a>
    @endif
@endsection

@section('member_content')
    <p class="text-secondary mb-4">Hi {{ auth()->user()->name }}, {{ $courses->isEmpty() && $taughtCourses->isEmpty() ? "here's how your writing is doing." : 'welcome back.' }}</p>

    @include('courses.partials.suggested-courses')

    @if ($taughtCourses->isNotEmpty())
        <div class="card mb-4" data-taught-courses>
            <div class="card-header d-flex align-items-center justify-content-between gap-2">
                <h3 class="card-title mb-0"><i class="bi bi-easel me-1"></i>{{ $taughtCourses->count() === 1 ? 'Course you teach' : 'Courses you teach' }}</h3>
                <a href="{{ route('instructor.courses.index') }}" class="small">My courses</a>
            </div>
            <div class="list-group list-group-flush">
                @foreach ($taughtCourses as $course)
                    @php
                        $links = array_filter([
                            ['Activities', 'bi-clipboard-check', route('instructor.courses.activities.index', $course)],
                            $course->isSelfPaced() ? null : ['Attendance', 'bi-person-check', route('instructor.courses.attendance', $course)],
                            $course->isSelfPaced() ? null : ['Results', 'bi-award', route('instructor.courses.results', $course)],
                            ['Students', 'bi-people', route('instructor.courses.students', $course)],
                            ['Classroom', 'bi-door-open', route('classroom.show', $course)],
                        ]);
                    @endphp
                    <div class="list-group-item px-4 py-3 d-flex flex-wrap align-items-center gap-3" data-taught-course="{{ $course->slug }}">
                        <div style="flex: 1 1 16rem; min-width: 0">
                            <a href="{{ route('instructor.courses.syllabus', $course) }}" class="fw-semibold">{{ $course->title }}</a>
                            <x-course-status-badge :course="$course" class="ms-1" />
                            <div class="small text-secondary">{{ trans_choice('{0} No students yet|{1} 1 student|[2,*] :count students', $course->students_count) }}@if ($course->classDetailsLabel()) &middot; {{ $course->classDetailsLabel() }}@endif</div>
                            <div class="d-flex flex-wrap column-gap-3 row-gap-1 mt-2 small">
                                @foreach ($links as [$label, $icon, $url])
                                    <a href="{{ $url }}"><i class="bi {{ $icon }} me-1"></i>{{ $label }}</a>
                                @endforeach
                            </div>
                        </div>
                        <a href="{{ route('instructor.courses.syllabus', $course) }}" class="btn btn-sm btn-accent"><i class="bi bi-pencil-square me-1"></i>Manage course</a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($courses->isNotEmpty())
        <div class="card mb-4" data-enrolled-courses>
            <div class="card-header d-flex align-items-center justify-content-between gap-2">
                <h3 class="card-title mb-0"><i class="bi bi-mortarboard me-1"></i>{{ $courses->count() === 1 ? 'Your course' : 'Your courses' }}</h3>
                <a href="{{ route('learning.index') }}" class="small">My learning</a>
            </div>
            <div class="list-group list-group-flush">
                @foreach ($courses as ['enrollment' => $enrollment, 'pages' => $pages])
                    @php
                        $course = $enrollment->course;
                    @endphp
                    <div class="list-group-item px-4 py-3 d-flex flex-wrap align-items-center gap-3" data-enrolled-course="{{ $course->slug }}">
                        <div style="flex: 1 1 16rem; min-width: 0">
                            <a href="{{ route('classroom.show', $course) }}" class="fw-semibold">{{ $course->title }}</a>
                            @if ($enrollment->isFinished())
                                <span class="badge bg-label-success ms-1">Finished</span>
                            @endif
                            <div class="small text-secondary">{{ $course->instructor->name }}@if ($course->classDetailsLabel()) &middot; {{ $course->classDetailsLabel() }}@endif</div>
                            <div class="d-flex flex-wrap column-gap-3 row-gap-1 mt-2 small">
                                @foreach ($pages as $page)
                                    @continue($page['key'] === 'lessons')
                                    <a href="{{ $page['url'] }}"><i class="bi {{ $page['icon'] }} me-1"></i>{{ $page['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                        <a href="{{ route('classroom.show', $course) }}" class="btn btn-sm btn-accent"><i class="bi bi-door-open me-1"></i>Go to classroom</a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($teaching)
        @php
            $doneSteps = collect($teaching['steps'])->where('done', true)->count();
            $nextStep = collect($teaching['steps'])->firstWhere('done', false);
        @endphp
        <div class="card mb-4" data-getting-started>
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h3 class="card-title mb-0 me-auto"><i class="bi bi-signpost-split me-1"></i>Getting started{{ $teaching['course'] ? ': '.$teaching['course']->title : '' }}</h3>
                @if (count($teaching['steps']) > 1)
                    <span class="small text-secondary">{{ $doneSteps }} of {{ count($teaching['steps']) }} done</span>
                @endif
            </div>
            <ol class="list-group list-group-flush list-group-numbered">
                @foreach ($teaching['steps'] as $step)
                    <li @class(['list-group-item d-flex align-items-start gap-2', 'text-secondary' => $step['done']])>
                        <div class="me-auto">
                            <a href="{{ $step['url'] }}" @class(['fw-semibold', 'text-decoration-line-through text-secondary' => $step['done']])>{{ $step['label'] }}</a>
                            @unless ($step['done'])
                                <div class="small text-secondary">{{ $step['hint'] }}</div>
                            @endunless
                        </div>
                        @if ($step['done'])
                            <i class="bi bi-check-circle-fill text-success" title="Done"><span class="visually-hidden">Done</span></i>
                        @elseif ($step === $nextStep)
                            <a href="{{ $step['url'] }}" class="btn btn-sm btn-accent">Start</a>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>
    @elseif (! auth()->user()->teachesCourses())
        <p class="small text-secondary" data-teaching-hint><i class="bi bi-mortarboard me-1"></i>Do you teach? Turn on <a href="{{ route('profile.edit') }}#teaching">I teach courses</a> in your profile to create courses.</p>
    @endif

    @if ($adminEditedPosts->isNotEmpty())
        <div class="alert alert-info" data-admin-edit-notice>
            <i class="bi bi-person-gear me-1"></i>
            An admin edited {{ trans_choice('{1} one of your posts|[2,*] :count of your posts', $adminEditedPosts->count()) }}. See what changed:
            <ul class="mb-0 mt-1">
                @foreach ($adminEditedPosts as $editedPost)
                    <li><a href="{{ route('posts.changes', $editedPost) }}">{{ $editedPost->title }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $tiles = [
            ['label' => 'Published', 'value' => $stats['published'], 'icon' => 'bi-globe2', 'tone' => 'success', 'note' => number_format($stats['total']).' posts in total'],
            ['label' => 'Scheduled', 'value' => $stats['scheduled'], 'icon' => 'bi-clock', 'tone' => 'info', 'note' => 'Go live by themselves'],
            ['label' => 'Drafts', 'value' => $stats['drafts'], 'icon' => 'bi-pencil', 'tone' => 'secondary', 'note' => 'Only you can see them'],
            ['label' => 'Private & restricted', 'value' => $stats['private'], 'icon' => 'bi-lock', 'tone' => 'warning', 'note' => 'Only you or invited readers'],
            ['label' => 'Views', 'value' => $stats['views'], 'icon' => 'bi-eye', 'tone' => 'primary', 'note' => 'On all your posts'],
            ['label' => 'Likes', 'value' => $stats['likes'], 'icon' => 'bi-hand-thumbs-up', 'tone' => 'danger', 'note' => 'From readers'],
            ['label' => 'Comments', 'value' => $stats['comments'], 'icon' => 'bi-chat', 'tone' => 'info', 'note' => 'On your posts'],
        ];
    @endphp

    <div class="row g-4 mb-4">
        @foreach ($tiles as $tile)
            <div class="col-sm-6 col-xl-3">
                <div class="card stat-tile h-100">
                    <div class="card-body d-flex align-items-start justify-content-between">
                        <div>
                            <span class="d-block text-secondary small mb-1">{{ $tile['label'] }}</span>
                            <div class="stat-value" data-stat="{{ str($tile['label'])->slug() }}">{{ number_format($tile['value']) }}</div>
                            <small class="text-secondary">{{ $tile['note'] }}</small>
                        </div>
                        <span class="stat-icon bg-label-{{ $tile['tone'] }}"><i class="bi {{ $tile['icon'] }}"></i></span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <h3 class="card-title mb-0">Recently updated</h3>
            @if (Route::has('posts.mine') && $recentPosts->isNotEmpty())
                <a href="{{ route('posts.mine') }}" class="small">All my posts</a>
            @endif
        </div>
        @if ($recentPosts->isEmpty())
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-journal-plus display-6 d-block mb-3"></i>
                You haven't written anything yet.
                @if (Route::has('posts.create'))
                    <div class="mt-3"><a href="{{ route('posts.create') }}" class="btn btn-accent">Write your first post</a></div>
                @endif
            </div>
        @else
            <div class="list-group list-group-flush recent-posts">
                @foreach ($recentPosts as $post)
                    <div class="list-group-item d-flex flex-wrap align-items-center gap-2 py-3 px-4">
                        <div class="me-auto text-truncate" style="min-width: 0; max-width: 100%;">
                            @if (Route::has('posts.edit'))
                                <a href="{{ route('posts.edit', $post) }}" class="fw-semibold text-truncate d-block">{{ $post->title }}</a>
                            @else
                                <span class="fw-semibold text-truncate d-block">{{ $post->title }}</span>
                            @endif
                            <small class="text-secondary">
                                {{ $post->category?->name ?? 'Uncategorised' }} &middot; updated {{ $post->updated_at->diffForHumans() }}
                            </small>
                        </div>
                        <x-post-status-badge :post="$post" />
                    </div>
                @endforeach
            </div>
        @endif
    </div>
@endsection
