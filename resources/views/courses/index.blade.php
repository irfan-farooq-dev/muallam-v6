@extends('layouts.app')

@section('title', 'Courses')
@section('meta_description', 'Courses on Muallam: learn with teachers in small groups, from cloud computing and databases to Arabic and the Quran.')

@section('content')
    <section class="section">
        <div class="container-fluid site-container">
            <x-breadcrumbs class="mb-2" :items="[['Courses']]" />
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
                <div>
                    <h2 class="h3 mb-1">Courses</h2>
                    <p class="text-secondary mb-0">Learn with a teacher, in a group, at set times.</p>
                </div>
                @auth
                    <a href="{{ route('instructor.courses.create') }}" class="btn btn-outline-accent"><i class="bi bi-mortarboard me-1"></i>Teach a course</a>
                @endauth
            </div>

            <form method="GET" action="{{ route('courses.index') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3" role="search">
                @if ($filters['category'] !== '')
                    <input type="hidden" name="category" value="{{ $filters['category'] }}">
                @endif
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control course-search" placeholder="Search courses" aria-label="Search courses">
                <select name="price" class="form-select w-auto" aria-label="Price" onchange="this.form.submit()">
                    <option value="" @selected($filters['price'] === '')>Free and paid</option>
                    <option value="free" @selected($filters['price'] === 'free')>Free only</option>
                    <option value="paid" @selected($filters['price'] === 'paid')>Paid only</option>
                </select>
                <select name="format" class="form-select w-auto" aria-label="Format" onchange="this.form.submit()">
                    <option value="" @selected($filters['format'] === '')>Any format</option>
                    @foreach (\App\Enums\Course\CourseDeliveryMode::cases() as $mode)
                        <option value="{{ $mode->value }}" @selected($filters['format'] === $mode->value)>{{ $mode->label() }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-accent"><i class="bi bi-search"></i><span class="visually-hidden">Search</span></button>
            </form>

            @if ($categories->isNotEmpty())
                <ul class="nav nav-pills post-filters mb-4" aria-label="Course categories">
                    <li class="nav-item">
                        <a href="{{ route('courses.index', array_filter(['price' => $filters['price'] ?: null, 'format' => $filters['format'] ?: null, 'q' => $filters['q'] ?: null])) }}"
                           @class(['nav-link', 'active' => $filters['category'] === ''])>All</a>
                    </li>
                    @foreach ($categories as $category)
                        <li class="nav-item">
                            <a href="{{ route('courses.index', array_filter(['category' => $category->slug, 'price' => $filters['price'] ?: null, 'format' => $filters['format'] ?: null, 'q' => $filters['q'] ?: null])) }}"
                               @class(['nav-link', 'active' => $filters['category'] === $category->slug])>{{ $category->name }}</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($courses->isEmpty())
                <div class="empty-state text-center text-secondary py-5">
                    <i class="bi bi-mortarboard display-6 d-block mb-3"></i>
                    @if (array_filter($filters))
                        No courses match. <a href="{{ route('courses.index') }}">Show all courses</a>
                    @else
                        No courses yet. Check back soon.
                    @endif
                </div>
            @else
                <div class="row g-3">
                    @foreach ($courses as $course)
                        <div class="col-md-6 col-lg-4 col-xxl-3">
                            @include('courses.partials.course-card', ['course' => $course])
                        </div>
                    @endforeach
                </div>

                @if ($courses->hasPages())
                    <div class="mt-4">{{ $courses->links() }}</div>
                @endif
            @endif
        </div>
    </section>
@endsection
