<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\CourseAttendance;
use App\Services\Course\CourseRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Classroom > Attendance: a student's own attendance as a chart and class by class, with the labs, quizzes and
 * other activities of each class. The instructor is sent to the full sheet.
 */
class StudentAttendanceController extends Controller
{
    public function __invoke(Request $request, Course $course, CourseAttendance $attendance, CourseRoster $roster): View|RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        abort_if($course->isSelfPaced(), 404);

        $mine = $attendance->forStudent($course, $request->user());

        // Joined before their roster row was there: try to match them now.
        if ($mine === null && ($enrollment = $course->enrollments()->whereBelongsTo($request->user())->first()) !== null) {
            $roster->linkEnrollment($enrollment);
            $mine = $attendance->forStudent($course, $request->user());
        }

        if ($mine === null && Gate::allows('manage', $course)) {
            return redirect()->route('instructor.courses.attendance', $course);
        }

        return view('courses.attendance', [
            'course' => $course,
            'attendance' => $mine,
        ]);
    }
}
