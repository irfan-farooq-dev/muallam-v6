@extends('admin.layouts.app')

@section('title', 'Courses')

@section('content')
    @if ($pendingCount > 0)
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" data-review-queue>
            <span><i class="bx bx-time-five me-1"></i><strong>{{ $pendingCount }}</strong> {{ \Illuminate\Support\Str::plural('course', $pendingCount) }} waiting for review.</span>
            @if ($filters['status'] !== 'pending_review')
                <a href="{{ route('admin.courses.index', ['status' => 'pending_review']) }}" class="btn btn-sm btn-warning">Show them</a>
            @endif
        </div>
    @endif

    <div class="card">
        <div class="card-body border-bottom">
            <form method="GET" action="{{ route('admin.courses.index') }}" class="row g-2 align-items-end" role="search">
                <div class="col-md-6">
                    <label for="search" class="form-label small">Search</label>
                    <input type="search" id="search" name="search" value="{{ $filters['search'] }}" class="form-control" placeholder="Title, code or instructor">
                </div>
                <div class="col-md-4">
                    <label for="status" class="form-label small">Status</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">All</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                    @if (array_filter($filters))
                        <a href="{{ route('admin.courses.index') }}" class="btn btn-outline-secondary" title="Clear filters"><i class="bx bx-x"></i></a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Instructor</th>
                        <th>Status</th>
                        <th>Price</th>
                        <th class="text-end">Students</th>
                        <th>Updated</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($courses as $course)
                        <tr>
                            <td style="min-width: 220px;">
                                <a href="{{ route('admin.courses.show', $course) }}" class="fw-semibold">{{ $course->title }}</a>
                                @if ($course->is_featured)
                                    <i class="bx bxs-star text-warning" title="Featured"></i>
                                @endif
                                <div class="small text-muted">{{ collect([$course->code, $course->category?->name ?? 'No category'])->filter()->implode(' · ') }}</div>
                            </td>
                            <td class="small">{{ $course->instructor->name }}</td>
                            <td><x-course-status-badge :course="$course" /></td>
                            <td class="text-nowrap small">{{ $course->priceLabel() }}</td>
                            <td class="text-end">{{ number_format($course->students_count) }}</td>
                            <td class="text-nowrap small"><x-local-time :at="$course->updated_at" relative /></td>
                            <td class="text-end">
                                <a href="{{ route('admin.courses.show', $course) }}" class="btn btn-sm btn-outline-primary">
                                    {{ $course->status === \App\Enums\Course\CourseStatus::PendingReview ? 'Review' : 'Open' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">{{ array_filter($filters) ? 'No courses match.' : 'No courses yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($courses->hasPages())
        <div class="mt-3">{{ $courses->links() }}</div>
    @endif
@endsection
