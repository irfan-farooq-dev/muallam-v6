{{-- Tabs of an existing course in the studio: Details | Syllabus. --}}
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
        <a href="{{ route('instructor.courses.students', $course) }}" @class(['nav-link', 'active' => request()->routeIs('instructor.courses.students')])>
            <i class="bi bi-people me-1"></i>Students
        </a>
    </li>
</ul>
