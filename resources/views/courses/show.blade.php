@extends('layouts.app')

@section('title', $course->title)
@section('meta_description', \Illuminate\Support\Str::limit($course->summary ?: strip_tags((string) $course->description), 155))
@if (! $course->isListed() || $course->isInviteOnly())
    @section('robots', 'noindex, nofollow')
@endif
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
            {{-- Like post pages, the trail stops at the category: the course title is the heading right below (and may equal the category's name). --}}
            <x-breadcrumbs class="mb-3" :ends-with-current-page="false"
                           :items="array_values(array_filter([['Courses', route('courses.index')], $course->category ? [$course->category->name, route('courses.index', ['category' => $course->category->slug])] : null]))" />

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
                    @if ($course->isInviteOnly() && $course->classDetailsLabel())
                        <div class="text-secondary small mb-2" data-class-details><i class="bi bi-mortarboard me-1"></i>{{ $course->classDetailsLabel() }}</div>
                    @endif
                    @if ($course->summary)
                        <p class="lead text-secondary">{{ $course->summary }}</p>
                    @endif
                    {{-- On phones the enrol box comes after the syllabus and reviews. --}}
                    @if (auth()->user()?->can('enroll', $course) || (auth()->guest() && $course->acceptsEnrollments()))
                        <a href="#enrol" class="btn btn-accent w-100 mb-3 d-lg-none" data-jump-to-enrol><i class="bi bi-mortarboard me-1"></i>{{ $course->is_free ? 'Enrol for free' : 'Enrol' }}</a>
                    @endif
                    @if ($course->rating_count > 0)
                        <a href="#reviews" class="d-inline-block mb-2 text-reset text-decoration-none"><x-star-rating :value="$course->rating_average" :count="$course->rating_count" /></a>
                    @endif

                    @if ($course->thumbnailUrl())
                        <img src="{{ $course->thumbnailUrl() }}" alt="" class="course-hero-cover my-3">
                    @endif

                    @if ($course->description)
                        <h2 class="h5 mt-4">About this course</h2>
                        <div class="post-content">{!! nl2br(e($course->description)) !!}</div>
                    @endif

                    @if ($updates->isNotEmpty())
                        <h2 class="h5 mt-5"><i class="bi bi-megaphone me-1"></i>What's new</h2>
                        @include('courses.partials.whats-new', ['updates' => $updates])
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
                                        @if ($course->sections->count() > 1)
                                            <div class="fw-semibold">{{ $section->title }}</div>
                                            @if ($section->description)
                                                <div class="small text-secondary">{{ $section->description }}</div>
                                            @endif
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
                                                        @if ($lecture->duration_minutes)
                                                            <span class="text-secondary ms-1">&middot; {{ $lecture->duration_minutes }} min</span>
                                                        @endif

                                                        @if ($canOpen)
                                                            <div class="lecture-details mt-2 mb-1 ps-1" x-show="open" x-cloak>
                                                                @if ($embedUrl = $lecture->videoEmbedUrl())
                                                                    <template x-if="open">
                                                                        <div class="ratio ratio-16x9 mb-2 classroom-video">
                                                                            <iframe src="{{ $embedUrl }}" title="{{ $lecture->title }}"
                                                                                    allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen"
                                                                                    referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                                                                        </div>
                                                                    </template>
                                                                @endif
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
                                                                            <span class="text-secondary">{{ \App\Support\FileSize::readable((int) $material->file_size) }}</span>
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

                    @include('courses.partials.reviews')
                </div>

                <aside class="col-lg-4 col-xxl-3 page-sidebar">
                    <div class="card sidebar-box course-summary-card">
                        <div class="card-body">
                            @if ($course->is_free)
                                <div class="course-price fs-3 mb-3">{{ $course->priceLabel() }}</div>
                            @else
                                {{-- Follows the promo code box in the enrol box ("course-price" event). --}}
                                <div class="course-price mb-3" data-course-price
                                     x-data="{ total: @js(\App\Services\Course\CoursePricing::format($quote['total'], $quote['currency'])), list: @js($course->priceLabel()), isDiscounted: @js($quote['discount'] > 0) }"
                                     @course-price.window="total = $event.detail.total; list = $event.detail.list; isDiscounted = $event.detail.isDiscounted">
                                    <span class="fs-3" x-text="total">{{ \App\Services\Course\CoursePricing::format($quote['total'], $quote['currency']) }}</span>
                                    <del class="text-secondary ms-2" x-show="isDiscounted" x-text="list" @if ($quote['discount'] <= 0) x-cloak @endif>{{ $course->priceLabel() }}</del>
                                    @if ($quote['promo']?->is_public)
                                        <div class="small text-success fw-semibold"><i class="bi bi-tag-fill me-1"></i>{{ $quote['promo']->discountLabel($quote['currency']) }}@if ($quote['promo']->expires_at) until <x-local-time :at="$quote['promo']->expires_at" format="date" />@endif</div>
                                    @endif
                                </div>
                            @endif
                            <ul class="list-unstyled course-facts small mb-3">
                                @if ($course->isSelfPaced())
                                    @php($lessonCount = $course->sections->sum(fn ($section) => $section->lectures->count()))
                                    @php($videoMinutes = $course->sections->sum(fn ($section) => $section->lectures->sum('duration_minutes')))
                                    <li class="d-flex justify-content-between py-2"><span class="text-secondary">Format</span><strong><i class="bi bi-play-btn me-1"></i>Self-paced</strong></li>
                                    <li class="d-flex justify-content-between py-2"><span class="text-secondary">Lessons</span><strong>{{ $lessonCount }}</strong></li>
                                    @if ($videoMinutes > 0)
                                        <li class="d-flex justify-content-between py-2"><span class="text-secondary">Video</span><strong>{{ $videoMinutes >= 60 ? intdiv($videoMinutes, 60).' h '.($videoMinutes % 60 ? ($videoMinutes % 60).' min' : '') : $videoMinutes.' min' }}</strong></li>
                                    @endif
                                    @if ($course->content_updated_at)
                                        <li class="d-flex justify-content-between py-2" data-last-updated><span class="text-secondary">Last updated</span><strong><x-local-time :at="$course->content_updated_at" format="month" /></strong></li>
                                    @endif
                                @else
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">{{ $course->start_date?->isPast() ? 'Started' : 'Starts' }}</span><strong>{{ $course->start_date?->format('j M Y') ?? 'To be announced' }}</strong></li>
                                @endif
                                @if ($course->end_date)
                                    <li class="d-flex justify-content-between py-2"><span class="text-secondary">{{ $course->end_date->isPast() ? 'Ended' : 'Ends' }}</span><strong>{{ $course->end_date->format('j M Y') }}</strong></li>
                                @endif
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Category</span><strong>{{ $course->category?->name ?? '—' }}</strong></li>
                                @can('manage', $course)
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Students</span>
                                    <strong>{{ number_format($studentsCount) }}{{ $course->max_students ? ' of '.$course->max_students : '' }}</strong></li>
                                @unless ($course->isSelfPaced())
                                <li class="d-flex justify-content-between py-2"><span class="text-secondary">Classes start with</span><strong>{{ $course->min_students }} {{ \Illuminate\Support\Str::plural('student', $course->min_students) }}</strong></li>
                                @endunless
                                @endcan
                            </ul>
                            @include('courses.partials.enrol-box')
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>
@endsection
