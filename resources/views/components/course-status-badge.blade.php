@props(['course'])
{{-- A course's status as a light badge (bg-label-* classes exist on the public site and in the admin panel). --}}
@php
    $tone = match ($course->status) {
        \App\Enums\Course\CourseStatus::Draft => 'secondary',
        \App\Enums\Course\CourseStatus::PendingReview => 'warning',
        \App\Enums\Course\CourseStatus::Enrolling => 'success',
        \App\Enums\Course\CourseStatus::InProgress => 'info',
        \App\Enums\Course\CourseStatus::Completed => 'primary',
        \App\Enums\Course\CourseStatus::Cancelled => 'danger',
        \App\Enums\Course\CourseStatus::Archived => 'secondary',
    };
@endphp
<span {{ $attributes->class(['badge', "bg-label-{$tone}", 'course-status-badge']) }} data-course-status="{{ $course->status->value }}">{{ $course->status->label() }}</span>
