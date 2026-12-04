{{-- One course in the public list. Expects $course with instructor and category loaded. --}}
<article class="course-card post-card card h-100">
    <a href="{{ route('courses.show', $course) }}" class="post-card-main d-flex flex-column flex-grow-1">
        @if ($course->thumbnailUrl())
            <img src="{{ $course->thumbnailUrl() }}" alt="" class="card-img-top course-card-image" loading="lazy">
        @else
            <div class="course-card-placeholder" aria-hidden="true"><i class="bi bi-mortarboard"></i></div>
        @endif
        <div class="card-body pb-3">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                @if ($course->category)
                    <span class="badge bg-label-primary">{{ $course->category->name }}</span>
                @endif
                <x-course-status-badge :course="$course" />
                @if ($course->is_featured)
                    <span class="badge bg-label-warning"><i class="bi bi-star-fill me-1"></i>Featured</span>
                @endif
            </div>
            <h3 class="h5 post-card-title mb-2">{{ $course->title }}</h3>
            @if ($course->summary)
                <p class="text-secondary mb-0">{{ \Illuminate\Support\Str::limit($course->summary, 140) }}</p>
            @endif
            @if ($course->rating_count > 0)
                <x-star-rating :value="$course->rating_average" :count="$course->rating_count" class="small mt-2" />
            @endif
        </div>
    </a>
    <div class="post-card-author d-flex flex-wrap align-items-center gap-2 small text-secondary">
        <x-user-avatar :user="$course->instructor" :size="24" />
        <span>{{ $course->instructor->name }}</span>
        @if ($course->datesLabel())
            <span>&middot;</span>
            <span title="{{ $course->isSelfPaced() ? 'Learn at your own pace' : 'Course dates' }}">@if ($course->isSelfPaced())<i class="bi bi-play-btn me-1"></i>@endif{{ $course->datesLabel() }}</span>
        @endif
        <span class="ms-auto course-price">{{ $course->priceLabel() }}</span>
    </div>
</article>
