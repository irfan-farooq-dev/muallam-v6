@extends('layouts.app')

@section('title', ($lecture ? $lecture->title.' · ' : '').$course->title)
@section('robots', 'noindex, nofollow')

@section('content')
    <section class="section classroom">
        <div class="container-fluid site-container">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <x-breadcrumbs :items="[['My learning', route('learning.index')], [$course->title, route('courses.show', $course)], ['Classroom']]" />
            </div>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <div>
                    <h1 class="h3 mb-1">{{ $course->title }}</h1>
                    <div class="small text-secondary">
                        <x-course-status-badge :course="$course" class="me-1" />
                        with {{ $course->instructor->name }}
                    </div>
                </div>
                @if ($canManage)
                    <div class="d-flex gap-2">
                        <a href="{{ route('instructor.courses.syllabus', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-list-ol me-1"></i>Edit syllabus</a>
                        <a href="{{ route('instructor.courses.students', $course) }}" class="btn btn-sm btn-outline-accent"><i class="bi bi-people me-1"></i>Students</a>
                    </div>
                @endif
            </div>

            <div class="row g-4">
                {{-- Syllabus: every lecture, the open one highlighted. --}}
                <aside class="col-lg-4 col-xxl-3">
                    <nav class="card classroom-syllabus" aria-label="Syllabus">
                        @forelse ($course->sections as $section)
                            <div class="classroom-section">
                                <div class="classroom-section-title">{{ $section->title }}</div>
                                <ol class="list-unstyled mb-0">
                                    @foreach ($section->lectures as $item)
                                        <li>
                                            <a href="{{ route('classroom.show', [$course, $item]) }}"
                                               @class(['classroom-lecture-link', 'active' => $lecture?->is($item)])
                                               @if ($lecture?->is($item)) aria-current="page" @endif>
                                                <span class="me-auto">{{ $item->title }}</span>
                                                @if ($item->scheduled_at)
                                                    <small class="text-secondary text-nowrap"><x-local-time :at="$item->scheduled_at" format="date" /></small>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        @empty
                            <div class="p-3 text-secondary small">The instructor hasn't added the syllabus yet.</div>
                        @endforelse

                        @if ($activities->isNotEmpty())
                            <div class="classroom-section" data-classroom-activities>
                                <div class="classroom-section-title"><i class="bi bi-clipboard-check me-1"></i>Activities</div>
                                <ul class="list-unstyled mb-0">
                                    @foreach ($activities as $item)
                                        @php($mine = $mySubmissions->get($item->id))
                                        <li>
                                            <a href="{{ route('classroom.activities.show', [$course, $item]) }}" class="classroom-lecture-link">
                                                <span class="me-auto">{{ $item->title }}</span>
                                                @if ($mine?->status === \App\Enums\Course\SubmissionStatus::Graded)
                                                    <small class="text-success text-nowrap">{{ rtrim(rtrim(number_format((float) $mine->obtained_marks, 2), '0'), '.') }}/{{ rtrim(rtrim(number_format((float) $item->total_marks, 2), '0'), '.') }}</small>
                                                @elseif ($mine)
                                                    <small class="text-secondary text-nowrap">{{ $mine->status->label() }}</small>
                                                @elseif ($item->due_at)
                                                    <small class="text-secondary text-nowrap">due <x-local-time :at="$item->due_at" format="date" /></small>
                                                @endif
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </nav>
                </aside>

                <div class="col-lg-8 col-xxl-9">
                    @if ($lecture === null)
                        <div class="empty-state text-center text-secondary py-5">
                            <i class="bi bi-hourglass-split display-6 d-block mb-3"></i>
                            No lectures yet. You'll find them here as the instructor adds them.
                        </div>
                    @else
                        <article class="card classroom-lecture">
                            <div class="card-body p-4">
                                <div class="small text-secondary mb-1">{{ $lecture->section->title }}</div>
                                <h2 class="h4 mb-3">{{ $lecture->title }}</h2>

                                @if ($lecture->scheduled_at || $lecture->meeting_url)
                                    <div class="classroom-meeting d-flex flex-wrap align-items-center gap-3 p-3 mb-4">
                                        @if ($lecture->scheduled_at)
                                            <span><i class="bi bi-calendar-event me-1"></i><x-local-time :at="$lecture->scheduled_at" /></span>
                                        @endif
                                        @if ($lecture->meeting_url)
                                            <a href="{{ $lecture->meeting_url }}" target="_blank" rel="noopener nofollow" class="btn btn-accent ms-auto">
                                                <i class="bi bi-camera-video me-1"></i>Join the class
                                            </a>
                                        @endif
                                    </div>
                                @endif

                                @if ($lecture->summary)
                                    <p class="mb-4">{!! nl2br(e($lecture->summary)) !!}</p>
                                @endif

                                @if ($lecture->materials->isNotEmpty())
                                    <h3 class="h6 text-uppercase text-secondary">Materials</h3>
                                    <ul class="list-unstyled mb-4 classroom-materials">
                                        @foreach ($lecture->materials as $material)
                                            <li class="py-1">
                                                @if ($material->kind === \App\Enums\Course\MaterialKind::Link)
                                                    <i class="bi bi-link-45deg me-1"></i><a href="{{ $material->url }}" target="_blank" rel="noopener nofollow">{{ $material->title }}</a>
                                                @else
                                                    <i class="bi bi-file-earmark-arrow-down me-1"></i><a href="{{ route('courses.materials.download', [$course, $lecture, $material]) }}">{{ $material->title }}</a>
                                                    <span class="small text-secondary">{{ \Illuminate\Support\Number::fileSize((int) $material->file_size, precision: 1) }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                {{-- The linked post, shown in full (approved students may read it even if it is private or restricted). --}}
                                @if ($lecture->post && Gate::allows('view', $lecture->post))
                                    <div class="classroom-reading border-top pt-4">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                                            <h3 class="h5 mb-0"><i class="bi bi-journal-text me-1"></i>{{ $lecture->post->title }}</h3>
                                            <a href="{{ route('posts.show', $lecture->post) }}" class="small" target="_blank">Open as a post</a>
                                        </div>
                                        <div class="post-content">{!! $lecture->post->body !!}</div>
                                    </div>
                                @endif

                                @if ($lecture->summary === null && $lecture->materials->isEmpty() && ! $lecture->post && ! $lecture->meeting_url && ! $lecture->scheduled_at)
                                    <p class="text-secondary mb-0">Nothing here yet. The instructor will add the details.</p>
                                @endif
                            </div>
                        </article>

                        <div class="d-flex justify-content-between gap-2 mt-3">
                            @if ($previous)
                                <a href="{{ route('classroom.show', [$course, $previous]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ \Illuminate\Support\Str::limit($previous->title, 40) }}</a>
                            @else
                                <span></span>
                            @endif
                            @if ($next)
                                <a href="{{ route('classroom.show', [$course, $next]) }}" class="btn btn-outline-secondary">{{ \Illuminate\Support\Str::limit($next->title, 40) }}<i class="bi bi-arrow-right ms-1"></i></a>
                            @endif
                        </div>
                    @endif

                    @can('leave', $course)
                        <form method="POST" action="{{ route('courses.leave', $course) }}" class="text-end mt-4"
                              onsubmit="return confirm('Leave this course? You will lose access to the classroom.')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-link btn-sm text-danger"><i class="bi bi-box-arrow-right me-1"></i>Leave the course</button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </section>
@endsection
