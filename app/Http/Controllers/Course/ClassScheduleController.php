<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\ClassScheduler;
use App\Services\Course\CourseAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Classroom > Schedule: every class of an instructor-led course (with called-off ones and their reasons) and the
 * academic term's calendar, for the course's students, with their own attendance.
 */
class ClassScheduleController extends Controller
{
    public function __invoke(Request $request, Course $course, ClassScheduler $scheduler, CourseAttendance $attendance): View
    {
        Gate::authorize('accessClassroom', $course);
        abort_if($course->isSelfPaced(), 404);

        $course->load('academicTerm.events', 'instructor:id,name');

        return view('courses.schedule', [
            'course' => $course,
            'plan' => $scheduler->plan($course),
            'nextClass' => $scheduler->upcoming($course, 1)->first(),
            'timetable' => $course->timetableSlots,
            'canManage' => Gate::allows('manage', $course),
            // A student on the roster sees their own attendance.
            'myAttendance' => $attendance->forStudent($course, $request->user()),
        ]);
    }
}
