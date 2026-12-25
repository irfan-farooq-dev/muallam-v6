<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\CourseResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Classroom > Marks: a student's own marks, part by part, once the instructor shows them. The instructor is sent to
 * the result sheet.
 */
class StudentMarksController extends Controller
{
    public function __invoke(Request $request, Course $course, CourseResults $results): View|RedirectResponse
    {
        Gate::authorize('accessClassroom', $course);
        abort_if($course->isSelfPaced(), 404);

        $entry = $course->rosterEntries()->whereBelongsTo($request->user())->first();

        if ($entry === null && Gate::allows('manage', $course)) {
            return redirect()->route('instructor.courses.results', $course);
        }

        $result = $entry !== null && $course->results_visible ? $results->forEntry($course, $entry, true) : null;

        return view('courses.marks', [
            'course' => $course,
            'entry' => $entry,
            'result' => $result,
            // How much of the 100 has marks so far.
            'markedWeight' => $result === null ? 0.0 : (float) $result['assessments']->filter(fn ($part): bool => $result['row']['parts'][$part->id]['score'] !== null)->sum('weight'),
        ]);
    }
}
