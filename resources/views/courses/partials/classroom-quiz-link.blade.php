{{-- A quiz in the classroom syllabus with the student's result. Expects $course, $quizItem, $quizResults. --}}
@php($result = $quizResults->get($quizItem->id))
<a href="{{ route('classroom.quizzes.show', [$course, $quizItem]) }}" class="classroom-lecture-link" data-classroom-quiz="{{ $quizItem->id }}">
    @if ($result['passed'] ?? false)
        <i class="bi bi-patch-check-fill text-success" title="Passed"><span class="visually-hidden">Passed:</span></i>
    @elseif ($result['best'] ?? null)
        <i class="bi bi-patch-exclamation text-warning" title="Not passed yet"><span class="visually-hidden">Not passed yet:</span></i>
    @else
        <i class="bi bi-patch-question text-secondary" aria-hidden="true"></i>
    @endif
    <span class="me-auto">{{ $quizItem->title }}</span>
    @if ($result['best'] ?? null)
        <small class="text-secondary text-nowrap">{{ $result['best']->percent }}%</small>
    @elseif (! $quizItem->is_published)
        <small class="text-warning text-nowrap">Draft</small>
    @elseif (! $quizItem->is_required)
        <small class="text-secondary text-nowrap">Optional</small>
    @endif
</a>
