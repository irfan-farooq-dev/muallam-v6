{{-- The student's finishing status in the classroom sidebar: what's left, or their certificate. --}}
<div class="classroom-completion small mt-2" data-classroom-completion>
    @if ($enrollment->completed_at)
        <div class="text-success fw-semibold"><i class="bi bi-trophy-fill me-1"></i>You finished this course</div>
        @if ($certificate && ! $certificate->isRevoked())
            <a href="{{ route('certificates.show', $certificate->code) }}" class="btn btn-sm btn-accent mt-2 w-100"><i class="bi bi-patch-check me-1"></i>Your certificate</a>
        @endif
    @elseif ($certificate?->isRevoked())
        <div class="text-secondary"><i class="bi bi-x-circle me-1"></i>Your certificate was withdrawn by the instructor.</div>
    @else
        <div class="text-secondary">
            @if ($completion['counts_lessons'])
                To finish: mark every lesson as done{{ $completion['quizzes_required'] ? ' and pass the required quizzes ('.$completion['quizzes_passed'].' of '.$completion['quizzes_required'].' passed)' : '' }}.
            @elseif ($course->status === \App\Enums\Course\CourseStatus::Completed && $completion['quizzes_required'])
                To finish: pass the required quizzes ({{ $completion['quizzes_passed'] }} of {{ $completion['quizzes_required'] }} passed).
            @else
                You finish when your instructor marks the course as completed{{ $completion['quizzes_required'] ? ', after passing the required quizzes ('.$completion['quizzes_passed'].' of '.$completion['quizzes_required'].' passed)' : '' }}.
            @endif
            @if ($course->gives_certificates)
                You'll get a certificate.
            @endif
        </div>
    @endif
</div>
