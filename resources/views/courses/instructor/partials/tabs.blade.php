{{-- Tabs of an existing course in the studio. --}}
<ul class="nav nav-pills post-filters mb-4" aria-label="Course sections">
    <li class="nav-item">
        <a href="{{ route('instructor.courses.edit', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.edit')])>
            <i class="bi bi-card-text me-1"></i>Details
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('instructor.courses.syllabus', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.syllabus')])>
            <i class="bi bi-list-ol me-1"></i>Syllabus
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('instructor.courses.activities.index', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.activities.*', 'instructor.courses.gradebook')])>
            <i class="bi bi-clipboard-check me-1"></i>Activities
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('instructor.courses.quizzes.index', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.quizzes.*')])>
            <i class="bi bi-patch-question me-1"></i>Quizzes
        </a>
    </li>
    @unless ($course->isSelfPaced())
        <li class="nav-item">
            <a href="{{ route('instructor.courses.schedule', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.schedule')])>
                <i class="bi bi-calendar-week me-1"></i>Schedule
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('instructor.courses.roster', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.roster')])>
                <i class="bi bi-person-lines-fill me-1"></i>Roster
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('instructor.courses.attendance', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.attendance*')])>
                <i class="bi bi-clipboard-check me-1"></i>Attendance
            </a>
        </li>
        <li class="nav-item">
            <a href="{{ route('instructor.courses.results', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.results*')])>
                <i class="bi bi-award me-1"></i>Results
            </a>
        </li>
    @endunless
    @if ($course->isListed())
        @php($unansweredQuestions = $course->questions()->whereNull('answered_at')->count())
        <li class="nav-item">
            <a href="{{ route('classroom.questions.index', $course) }}" class="nav-link">
                <i class="bi bi-chat-square-text me-1"></i>Q&amp;A
                @if ($unansweredQuestions > 0)
                    <span class="badge bg-warning text-dark ms-1" title="Unanswered questions">{{ $unansweredQuestions }}</span>
                @endif
            </a>
        </li>
    @endif
    <li class="nav-item">
        <a href="{{ route('instructor.courses.feedback', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.feedback')])>
            <i class="bi bi-chat-heart me-1"></i>Feedback
        </a>
    </li>
    <li class="nav-item">
        <a href="{{ route('instructor.courses.updates.index', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.updates.*')])>
            <i class="bi bi-megaphone me-1"></i>Updates
        </a>
    </li>
    @unless ($course->is_free)
        <li class="nav-item">
            <a href="{{ route('instructor.courses.promo-codes.index', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.promo-codes.*')])>
                <i class="bi bi-tag me-1"></i>Promo codes
            </a>
        </li>
    @endunless
    <li class="nav-item">
        <a href="{{ route('instructor.courses.students', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.students')])>
            <i class="bi bi-people me-1"></i>Students
        </a>
    </li>
</ul>
