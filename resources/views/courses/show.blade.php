@extends('layouts.app')

@section('title', $course->title)
@section('meta_description', \Illuminate\Support\Str::limit($course->summary ?: strip_tags((string) $course->description), 155))
@unless ($course->isListed())
    @section('robots', 'noindex, nofollow')
@endunless
@if ($course->thumbnailUrl())
    @section('og_image', $course->thumbnailUrl())
@endif

@section('content')
    @unless ($course->isListed())
        <div class="preview-banner">
            <div class="container-fluid site-container d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                <span><i class="bi bi-eye-slash me-1"></i><strong>Not listed.</strong> Only the instructor and admins can see this page ({{ $course->status->label() }}).</span>
                @if ($canManage)
                    <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-sm btn-outline-accent">Edit course</a>
                @endif
            </div>
        </div>
    @endunless

    <section class="section">
        <div class="container-fluid site-container">
            <x-breadcrumbs class="mb-3" :items="array_values(array_filter([['Courses', route('courses.index')], $course->category ? [$course->category->name, route('courses.index', ['category' => $course->category->slug])] : null, [$course->title]]))" />

            <div class="row g-4 gx-lg-5">
                <div class="col-lg-8 col-xxl-9">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <x-course-status-badge :course="$course" />
                        @if ($course->code)
                            <span class="badge bg-label-secondary">{{ $course->code }}</span>
                        @endif
                        @if ($course->is_featured)
                            <span class="badge bg-label-warning"><i class="bi bi-star-fill me-1"></i>Featured</span>
                        @endif
                    </div>
                    <h1 class="h2 mb-2">{{ $course->title }}</h1>
                    @if ($course->summary)
                        <p class="lead text-secondary">{{ $course->summary }}</p>
                    @endif

                    @if ($course->thumbnailUrl())
                        <img src="{{ $course->thumbnailUrl() }}" alt="" class="course-hero-cover my-3">
                    @endif

                    @if ($course->description)
                        <h2 class="h5 mt-4">About this course</h2>
                        <div class="post-content">{!! nl2br(e($course->description)) !!}</div>
                    @endif

                    <h2 class="h5 mt-5">Syllabus</h2>
                    @php($isClassMember = $canManage || $course->isEnrolledBy(auth()->user()))
                    @if ($course->sections->isEmpty())
                        <p class="text-secondary">The instructor hasn't published the syllabus yet.</p>
                    @else
                        <div class="course-syllabus">
                            @foreach ($course->sections as $section)
                                <div class="card mb-2">
                                    <div class="card-body py-3">
                                        <div class="fw-semibold">{{ $section->title }}</div>
                                        @if ($section->description)
                                            <div class="small text-secondary">{{ $section->description }}</div>
                                        @endif
                                        @if ($section->lectures->isNotEmpty())
                                            <ol class="small mb-0 mt-2 course-syllabus-lectures">
                                                @foreach ($section->lectures as $lecture)
                                                    @php($canOpen = auth()->user()?->can('viewLecture', [$course, $lecture]) ?? ($lecture->is_free_preview && $course->isListed()))
                                                    <li class="py-1" x-data="{ open: false }">
                                                        @if ($canOpen)
                                                            <button type="button" class="btn btn-link btn-sm p-0 text-start" @click="open = !open" :aria-expanded="open">
                                                                {{ $lecture->title }} <i class="bi" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
                                                            </button>
                                                        @else
                                                            <span class="text-secondary">{{ $lecture->title }}</span>
                                                            <i class="bi bi-lock text-secondary ms-1" title="For enrolled students" aria-label="For enrolled students"></i>
                                                        @endif
                                                        @if ($lecture->is_free_preview)
                                                            <span class="badge bg-label-success ms-1">Free preview</span>
                                                        @endif

                                                        @if ($canOpen)
                                                            <div class="lecture-details mt-2 mb-1 ps-1" x-show="open" x-cloak>
                                                                @if ($lecture->summary)
                                                                    <p class="text-secondary mb-2">{!! nl2br(e($lecture->summary)) !!}</p>
                                                                @endif
                                                                @if ($isClassMember && $lecture->scheduled_at)
                                                                    <div class="mb-1"><i class="bi bi-calendar-event me-1"></i><x-local-time :at="$lecture->scheduled_at" /></div>
                                                                @endif
                                                                @if ($isClassMember && $lecture->meeting_url)
                                                                    <div class="mb-1"><i class="bi bi-camera-video me-1"></i><a href="{{ $lecture->meeting_url }}" target="_blank" rel="noopener nofollow">Join the class</a></div>
                                                                @endif
                                                                @if ($lecture->post && ($isClassMember || $lecture->post->status === \App\Enums\PostStatus::Published))
                                                                    <div class="mb-1"><i class="bi bi-journal-text me-1"></i>Reading: <a href="{{ route('posts.show', $lecture->post) }}">{{ $lecture->post->title }}</a></div>
                                                                @endif
                                                                @foreach ($lecture->materials as $material)
                                                                    <div class="mb-1">
                                                                        @if ($material->kind === \App\Enums\Course\MaterialKind::Link)
                                                                            <i class="bi bi-link-45deg me-1"></i><a href="{{ $material->url }}" target="_blank" rel="noopener nofollow">{{ $material->title }}</a>
                                                                        @else
                                                                            <i class="bi bi-file-earmark-arrow-down me-1"></i><a href="{{ route('courses.materials.download', [$course, $lecture, $material]) }}">{{ $material->title }}</a>
                                                                            <span class="text-secondary">{{ \Illuminate\Support\Number::fileSize((int) $material->file_size, precision: 1) }}</span>
                                                                        @endif
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ol>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="author-box d-flex gap-3 align-items-start mt-5 p-4">
                        <x-user-avatar :user="$course->instructor" :size="56" />
                        <div>
                            <div class="small text-secondary">Instructor</div>
                            <div class="fw-semibold mb-1">{{ $course->instructor->name }}</div>
                            @if ($course->instructor->is_bio_public && $course->instructor->bio)
                                <div class="author-bio small text-secondary mb-2">{!! nl2br(e($course->instructor->bio)) !!}</div>
                            @endif
                            @if ($course->instructor->is_bio_public)
                                <x-social-links :user="$course->instructor" class="mb-2" />
                                <a href="{{ route('users.bio', $course->instructor->slug) }}" class="small">About {{ $course->instructor->name }}</a>
                                <span class="text-secondary small mx-1">&middot;</span>
                            @endif
                            <a href="{{ route('users.posts', $course->instructor->slug) }}" class="small">Posts by {{ $course->instructor->name }}</a>
                        </div>
                    </div>
                </div>

                <aside class="col-lg-4 col-xxl-3 page-sidebar">
                    <div class="card sidebar-box course-summary-card">
                        <div class="card-body">
                            <div class="course-price fs-3 mb-3">{{ $course->priceLabel() }}</div>
                            <ul class="list-unstyled course-facts small mb-3">
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Starts</span><strong>{{ $course->start_date?->format('j M Y') ?? 'To be announced' }}</strong></li>
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Category</span><strong>{{ $course->category?->name ?? '—' }}</strong></li>
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Students</span>
                                    <strong>{{ number_format($studentsCount) }}{{ $course->max_students ? ' of '.$course->max_students : '' }}</strong></li>
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Classes start with</span><strong>{{ $course->min_students }} {{ \Illuminate\Support\Str::plural('student', $course->min_students) }}</strong></li>
                            </ul>
                            {{-- Enrolling arrives in a later update of the Courses module. --}}
                            <button type="button" class="btn btn-accent w-100" disabled>Enrolment opens soon</button>
                            @if ($canManage)
                                <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-outline-secondary w-100 mt-2"><i class="bi bi-pencil me-1"></i>Edit course</a>
                            @endif
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>
@endsection
