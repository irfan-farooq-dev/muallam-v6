<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The student's side: "My learning" (their courses and upcoming classes) and the classroom of one course.
 */
class ClassroomController extends Controller
{
    private const UPCOMING_CLASSES = 6;

    public function index(Request $request): View
    {
        $enrollments = $request->user()->courseEnrollments()
            ->with(['course.instructor:id,name,slug,avatar', 'course.category:id,name,slug'])
            ->latest('updated_at')
            ->get();

        $current = $enrollments->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Approved
            && in_array($enrollment->course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true))->values();

        return view('courses.learning', [
            'current' => $current,
            'pending' => $enrollments->where('status', EnrollmentStatus::Pending)->values(),
            'finished' => $enrollments->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Approved
                && $enrollment->course->status === CourseStatus::Completed)->values(),
            'past' => $enrollments->whereIn('status', [EnrollmentStatus::Rejected, EnrollmentStatus::Dropped, EnrollmentStatus::Cancelled])->values(),
            'upcoming' => CourseLecture::query()
                ->with('section.course:id,title,slug')
                ->whereHas('section', fn ($query) => $query->whereIn('course_id', $current->pluck('course_id')))
                ->where('scheduled_at', '>=', now()->subHour())
                ->orderBy('scheduled_at')
                ->limit(self::UPCOMING_CLASSES)
                ->get(),
            // Published activities in current courses, due from now on, that the student hasn't handed in yet.
            'dueSoon' => CourseActivity::query()
                ->with('course:id,title,slug')
                ->whereIn('course_id', $current->pluck('course_id'))
                ->where('is_published', true)
                ->where('requires_submission', true)
                ->where('due_at', '>=', now())
                ->whereDoesntHave('submissions', fn ($query) => $query->whereBelongsTo($request->user()))
                ->orderBy('due_at')
                ->limit(self::UPCOMING_CLASSES)
                ->get(),
        ]);
    }

    /**
     * The classroom: the syllabus on the side and one lecture open (the next scheduled one, else the first).
     */
    public function show(Request $request, Course $course, ?CourseLecture $lecture = null): View
    {
        Gate::authorize('accessClassroom', $course);

        $course->load(['instructor', 'sections.lectures.materials', 'sections.lectures.post']);
        $lectures = $course->sections->flatMap->lectures->values();
        $lecture ??= $lectures->first(fn (CourseLecture $item): bool => $item->scheduled_at?->isFuture() ?? false) ?? $lectures->first();

        if ($lecture !== null) {
            $lecture = $lectures->firstWhere('id', $lecture->getKey());
        }

        $position = $lecture ? $lectures->search(fn (CourseLecture $item): bool => $item->is($lecture)) : false;

        return view('courses.classroom', [
            'course' => $course,
            'lecture' => $lecture,
            'previous' => $position !== false && $position > 0 ? $lectures[$position - 1] : null,
            'next' => $position !== false ? $lectures->get($position + 1) : null,
            'canManage' => $request->user()->can('manage', $course),
            'enrollment' => $course->enrollments()->whereBelongsTo($request->user())->first(),
            'activities' => $course->activities()
                ->when(! $request->user()->can('manage', $course), fn ($query) => $query->where('is_published', true))
                ->get(),
            'mySubmissions' => ActivitySubmission::query()
                ->whereBelongsTo($request->user())
                ->whereIn('course_activity_id', $course->activities()->select('id'))
                ->get()
                ->keyBy('course_activity_id'),
        ]);
    }
}
