<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveCourseChangeRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Services\Course\CourseChangeRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Instructor studio > Details > "Request a change": once a course is approved, its main details change only when an
 * admin approves. The form starts from the waiting request's values (if any), else the course's.
 */
class InstructorCourseChangeController extends Controller
{
    public function __construct(private readonly CourseChangeRequests $changeRequests) {}

    public function show(Course $course): View
    {
        Gate::authorize('manage', $course);
        abort_unless($course->hasLockedDetails(), 404);

        $pending = $course->pendingChangeRequest();

        return view('courses.instructor.change-request', [
            'course' => $course,
            'pending' => $pending,
            // The form shows the course as it would be with the waiting request applied.
            'proposed' => (clone $course)->forceFill(collect($pending?->changes ?? [])->except('thumbnail')->all()),
            'history' => $course->changeRequests()->with('reviewedBy:id,name')->get()->reject(fn ($item): bool => $item->is($pending))->values(),
            'categories' => CourseCategory::active()
                ->when($course->course_category_id, fn ($query) => $query->orWhere('id', $course->course_category_id))
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'is_active']),
            'currencies' => config('muallam.course_currencies'),
            'canRequest' => Gate::allows('requestChanges', $course),
        ]);
    }

    public function store(SaveCourseChangeRequest $request, Course $course): RedirectResponse
    {
        $changeRequest = $this->changeRequests->submit(
            $course,
            $request->user(),
            $request->details(),
            $request->file('thumbnail'),
            $request->boolean('remove_thumbnail'),
            $request->validated('reason'),
        );

        if ($changeRequest === null) {
            return back()->withInput()->withErrors(['reason' => 'Nothing was changed. Edit the details you want to change, then send the request.']);
        }

        return redirect()->route('instructor.courses.changes', $course)
            ->with('success', 'Your request was sent to the admins. The course keeps its current details until they approve it.');
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('requestChanges', $course);

        $pending = $course->pendingChangeRequest();
        abort_if($pending === null, 404);

        $this->changeRequests->withdraw($pending);

        return redirect()->route('instructor.courses.changes', $course)->with('success', 'Your request was withdrawn.');
    }
}
