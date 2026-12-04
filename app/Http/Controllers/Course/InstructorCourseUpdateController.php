<?php

namespace App\Http\Controllers\Course;

use App\Enums\NotificationKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveCourseUpdateRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseUpdate;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio > Updates: "What's new" notes shown on the course page and in the classroom. Posting one can
 * notify the enrolled students. `?edit={id}` opens a note in the form instead of a new one.
 */
class InstructorCourseUpdateController extends Controller
{
    public function __construct(private readonly Notifier $notifier) {}

    public function index(Request $request, Course $course): View
    {
        Gate::authorize('manage', $course);

        $updates = $course->updates()->get();

        return view('courses.instructor.updates', [
            'course' => $course,
            'updates' => $updates,
            'editing' => $updates->firstWhere('id', $request->integer('edit')),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function store(SaveCourseUpdateRequest $request, Course $course): RedirectResponse
    {
        $update = $course->updates()->make($request->safe()->only(['title', 'body']));
        $update->user_id = $request->user()->getKey();
        $update->save();

        if ($request->validated('notify_students')) {
            $this->notifier->courseChanged(
                $course,
                NotificationKind::CourseUpdatePosted,
                "What's new in “{$course->title}”: {$update->title}",
                Str::limit($update->body, 160),
            );
        }

        return redirect()->route('instructor.courses.updates.index', $course)->with('success', $request->validated('notify_students')
            ? 'The update is posted and your students were notified.'
            : 'The update is posted.');
    }

    public function update(SaveCourseUpdateRequest $request, Course $course, CourseUpdate $update): RedirectResponse
    {
        $update->update($request->safe()->only(['title', 'body']));

        return redirect()->route('instructor.courses.updates.index', $course)->with('success', 'The update is saved.');
    }

    public function destroy(Course $course, CourseUpdate $update): RedirectResponse
    {
        Gate::authorize('update', $course);

        $update->delete();

        return redirect()->route('instructor.courses.updates.index', $course)->with('success', 'The update is deleted.');
    }
}
