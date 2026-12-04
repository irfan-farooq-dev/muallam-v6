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
    // A self-paced course has no start: while it takes students it is simply open.
    $isOpenSelfPaced = $course->isSelfPaced() && in_array($course->status, [\App\Enums\Course\CourseStatus::Enrolling, \App\Enums\Course\CourseStatus::InProgress], true);
    // "Completed" on a self-paced course means its instructor closed it to new students.
    $isClosedSelfPaced = $course->isSelfPaced() && $course->status === \App\Enums\Course\CourseStatus::Completed;
    $tone = $isOpenSelfPaced ? 'success' : ($isClosedSelfPaced ? 'secondary' : $tone);
    $label = $isOpenSelfPaced ? 'Open' : ($isClosedSelfPaced ? 'Closed to new students' : $course->status->label());
@endphp
<span {{ $attributes->class(['badge', "bg-label-{$tone}", 'course-status-badge']) }} data-course-status="{{ $course->status->value }}">{{ $label }}</span>
