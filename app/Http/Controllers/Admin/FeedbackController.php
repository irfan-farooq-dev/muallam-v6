<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Courses > Feedback: every student's answers with their name. Closed to an admin for the courses they teach
 * themselves, because students are told their instructor gets the answers without names.
 */
class FeedbackController extends Controller
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request, Course $course): View
    {
        abort_if($course->isTaughtBy($request->user()), 403, 'You teach this course, so you see its feedback without names, in the Feedback tab of the course.');

        return view('admin.courses.feedback', [
            'course' => $course->load('instructor:id,name'),
            'responses' => $course->feedback()->with(['user:id,name,email', 'rosterEntry:id,name,roll_number,email'])->latest('created_at')->orderBy('id')->paginate(self::PER_PAGE),
        ]);
    }
}
