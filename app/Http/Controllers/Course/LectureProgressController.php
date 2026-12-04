<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Services\Course\CourseCompletion;
use App\Services\Course\CourseProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * An approved student marks a lesson as done (or not done again). The instructor and admins can open the classroom
 * but have no progress of their own.
 */
class LectureProgressController extends Controller
{
    public function __construct(private readonly CourseProgress $progress, private readonly CourseCompletion $completion) {}

    public function store(Request $request, Course $course, CourseLecture $lecture): RedirectResponse
    {
        $enrollment = $this->enrollment($request, $course);
        $this->progress->markComplete($enrollment, $lecture);

        if ($this->completion->refresh($enrollment->setRelation('course', $course))) {
            return redirect()->route('classroom.show', [$course, $lecture])->with('success', 'You have finished the course. Congratulations!');
        }

        $next = $this->progress->lecturesInOrder($course)
            ->skipUntil(fn (CourseLecture $item): bool => $item->is($lecture))
            ->skip(1)
            ->first();

        return redirect()
            ->route('classroom.show', [$course, $next ?? $lecture])
            ->with('status', $next ? 'Lesson marked as done. On to the next one.' : 'Lesson marked as done.');
    }

    public function destroy(Request $request, Course $course, CourseLecture $lecture): RedirectResponse
    {
        $this->progress->markIncomplete($this->enrollment($request, $course), $lecture);

        return redirect()->route('classroom.show', [$course, $lecture])->with('status', 'Lesson marked as not done.');
    }

    private function enrollment(Request $request, Course $course): CourseEnrollment
    {
        Gate::authorize('accessClassroom', $course);

        $enrollment = $course->enrollments()
            ->whereBelongsTo($request->user())
            ->where('status', EnrollmentStatus::Approved)
            ->first();

        abort_if($enrollment === null, 403, 'Only enrolled students keep track of their progress.');

        return $enrollment;
    }
}
