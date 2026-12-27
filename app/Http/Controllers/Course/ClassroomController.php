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
use App\Services\Course\ClassroomPages;
use App\Services\Course\ClassScheduler;
use App\Services\Course\CourseAttendance;
use App\Services\Course\CourseCompletion;
use App\Services\Course\CourseProgress;
use App\Services\Course\QuizAttempts;
use App\Services\Course\SuggestedCourses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The student's side: "My learning" (their courses and upcoming classes) and the classroom of one course.
 */
class ClassroomController extends Controller
{
    private const UPCOMING_CLASSES = 6;

    private const UPDATES_SHOWN = 3;

    private const NEXT_CLASSES_SHOWN = 2;

    public function index(Request $request, CourseProgress $progress, SuggestedCourses $suggestions): View
    {
        $enrollments = $request->user()->courseEnrollments()
            ->with(['course.instructor:id,name,slug,avatar', 'course.category:id,name,slug', 'certificate'])
            ->latest('updated_at')
            ->get();

        // Finished: the student completed the course, or an instructor-led course is over. A closed self-paced course
        // ("completed" status) stays current for its students until they finish it.
        $finished = $enrollments->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Approved
            && ($enrollment->isCompleted() || (! $enrollment->course->isSelfPaced() && $enrollment->course->status === CourseStatus::Completed)))->values();

        $current = $enrollments->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->status === EnrollmentStatus::Approved
            && ! $finished->contains($enrollment)
            && ($enrollment->course->isSelfPaced()
                ? in_array($enrollment->course->status, [CourseStatus::Enrolling, CourseStatus::InProgress, CourseStatus::Completed], true)
                : in_array($enrollment->course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true)))->values();

        return view('courses.learning', [
            'suggestedCourses' => $suggestions->for($request->user()),
            'current' => $current,
            'progress' => $progress->forEnrollments($current->concat($finished)),
            'pending' => $enrollments->where('status', EnrollmentStatus::Pending)->values(),
            'finished' => $finished,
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
    public function show(Request $request, Course $course, CourseProgress $progress, QuizAttempts $quizAttempts, CourseCompletion $completion, ClassScheduler $scheduler, CourseAttendance $attendance, ClassroomPages $pages, ?CourseLecture $lecture = null): View
    {
        Gate::authorize('accessClassroom', $course);

        $course->load(['instructor', 'sections.lectures.materials', 'sections.lectures.post']);
        $lectures = $course->sections->flatMap->lectures->values();
        $enrollment = $course->enrollments()->whereBelongsTo($request->user())->first();
        $tracksProgress = $enrollment?->status === EnrollmentStatus::Approved;

        if ($lecture === null && $tracksProgress && $course->isSelfPaced()) {
            $lecture = $progress->resumeLecture($enrollment, $lectures);
        }

        $lecture ??= $lectures->first(fn (CourseLecture $item): bool => $item->scheduled_at?->isFuture() ?? false) ?? $lectures->first();

        if ($lecture !== null) {
            $lecture = $lectures->firstWhere('id', $lecture->getKey());
        }

        if ($lecture !== null && $tracksProgress) {
            $progress->recordVisit($enrollment, $lecture);
        }

        $position = $lecture ? $lectures->search(fn (CourseLecture $item): bool => $item->is($lecture)) : false;

        return view('courses.classroom', [
            'course' => $course,
            'lecture' => $lecture,
            'previous' => $position !== false && $position > 0 ? $lectures[$position - 1] : null,
            'next' => $position !== false ? $lectures->get($position + 1) : null,
            'canManage' => $request->user()->can('manage', $course),
            'enrollment' => $enrollment,
            'tracksProgress' => $tracksProgress,
            'completedIds' => $tracksProgress ? $progress->completedLectureIds($enrollment) : collect(),
            'progressSummary' => $tracksProgress ? $progress->summary($enrollment) : null,
            'completion' => $tracksProgress ? $completion->requirements($enrollment->setRelation('course', $course)) : null,
            'certificate' => $tracksProgress ? $enrollment->certificate : null,
            'updates' => $course->updates()->limit(self::UPDATES_SHOWN)->get(),
            // Instructor-led classes on a timetable: the next ones, and a link to the full schedule.
            'nextClasses' => $course->isSelfPaced() ? collect() : $scheduler->upcoming($course, self::NEXT_CLASSES_SHOWN),
            // University classes with a roster: the student's own attendance (null when not matched to the roster).
            'hasAttendance' => $hasAttendance = ! $course->isSelfPaced() && $course->rosterEntries()->exists(),
            'myAttendance' => $hasAttendance ? $attendance->forStudent($course, $request->user()) : null,
            'quizzes' => $course->quizzes()
                ->when(! $request->user()->can('manage', $course), fn ($query) => $query->where('is_published', true))
                ->get(),
            'quizResults' => $tracksProgress ? $quizAttempts->resultsFor($course, $enrollment) : collect(),
            'activities' => $activities = $course->activities()
                ->when(! $request->user()->can('manage', $course), fn ($query) => $query->where('is_published', true))
                ->get(),
            'mySubmissions' => ActivitySubmission::query()
                ->whereBelongsTo($request->user())
                ->whereIn('course_activity_id', $activities->modelKeys())
                ->get()
                ->keyBy('course_activity_id')
                ->map(fn (ActivitySubmission $submission): ?ActivitySubmission => $submission->forStudent($activities->find($submission->course_activity_id)))
                ->filter(),
            'showsMarks' => $tracksProgress && $pages->showsMarks($course, $request->user()),
        ]);
    }
}
