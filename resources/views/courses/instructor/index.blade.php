@extends('layouts.member')

@section('title', 'My courses')

@section('page_actions')
    <a href="{{ route('instructor.courses.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i>New course</a>
@endsection

@section('member_content')
    <p class="text-secondary mb-4">
        Courses you teach. Write a draft, then send it for review; an admin approves it before it is listed on the
        <a href="{{ route('courses.index') }}">courses page</a>.
    </p>

    <div class="card">
        @if ($courses->isEmpty())
            <div class="card-body text-center text-secondary py-5">
                <i class="bi bi-mortarboard display-6 d-block mb-3"></i>
                You aren't teaching any courses yet.
                <div class="mt-3"><a href="{{ route('instructor.courses.create') }}" class="btn btn-accent">Create your first course</a></div>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Course</th>
                            <th>Status</th>
                            <th>Price</th>
                            <th class="text-end">Students</th>
                            <th>Starts</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($courses as $course)
                            <tr>
                                <td style="min-width: 220px;">
                                    <a href="{{ route('instructor.courses.edit', $course) }}" class="fw-semibold">{{ $course->title }}</a>
                                    <div class="small text-secondary">
                                        {{ collect([$course->code, $course->category?->name ?? 'No category'])->filter()->implode(' · ') }}
                                    </div>
                                    @if ($course->review_note && $course->status === \App\Enums\Course\CourseStatus::Draft)
                                        <div class="small text-warning-emphasis"><i class="bi bi-arrow-return-left me-1"></i>An admin asked for changes</div>
                                    @endif
                                </td>
                                <td><x-course-status-badge :course="$course" /></td>
                                <td class="text-nowrap">{{ $course->priceLabel() }}</td>
                                <td class="text-end">{{ number_format($course->students_count) }}{{ $course->max_students ? ' / '.$course->max_students : '' }}</td>
                                <td class="text-nowrap small">
                                    @if ($course->isSelfPaced())
                                        <i class="bi bi-play-btn me-1"></i>Self-paced
                                    @elseif ($course->start_date)
                                        {{ $course->start_date->format('j M Y') }}
                                        @if ($course->end_date)
                                            <div class="text-secondary">to {{ $course->end_date->format('j M Y') }}</div>
                                        @endif
                                    @else
                                        <span class="text-secondary">Not set</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('courses.show', $course) }}" class="btn btn-sm btn-outline-secondary" target="_blank"
                                       title="{{ $course->isListed() ? 'View the course page' : 'Preview the course page (only you and admins can see it)' }}"
                                       aria-label="View {{ $course->title }}"><i class="bi bi-eye"></i></a>
                                    @can('update', $course)
                                        <a href="{{ route('instructor.courses.edit', $course) }}" class="btn btn-sm btn-outline-accent" aria-label="Edit {{ $course->title }}" title="Details"><i class="bi bi-pencil"></i></a>
                                    @endcan
                                    <a href="{{ route('instructor.courses.syllabus', $course) }}" class="btn btn-sm btn-outline-accent" aria-label="Syllabus of {{ $course->title }}" title="Syllabus"><i class="bi bi-list-ol"></i></a>
                                    @can('duplicate', $course)
                                        <form method="POST" action="{{ route('instructor.courses.duplicate', $course) }}" class="d-inline" data-confirm-tone="primary"
                                              data-confirm="{{ 'Make a copy of "'.$course->title.'"? You get a new draft with the same lessons, materials, activities and quizzes (no students).' }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Duplicate {{ $course->title }}" title="Duplicate"><i class="bi bi-copy"></i></button>
                                        </form>
                                    @endcan
                                    @can('delete', $course)
                                        <form method="POST" action="{{ route('instructor.courses.destroy', $course) }}" class="d-inline"
                                              data-confirm="{{ 'Delete the course "'.$course->title.'"? This cannot be undone.' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $course->title }}"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
