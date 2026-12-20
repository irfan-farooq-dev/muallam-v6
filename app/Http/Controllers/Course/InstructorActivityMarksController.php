<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Services\Course\ActivityMarks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * University classes: entering an activity's marks for the whole roster on one screen, and importing many
 * activities' marks from a gradebook CSV (by roll number). Works for students who never signed up too.
 */
class InstructorActivityMarksController extends Controller
{
    public function __construct(private ActivityMarks $marks) {}

    public function edit(Course $course, CourseActivity $activity): View
    {
        Gate::authorize('update', $course);

        $entries = $course->rosterEntries()->get();

        return view('courses.instructor.activities.marks', [
            'course' => $course,
            'activity' => $activity,
            'entries' => $entries,
            'submissions' => $this->marks->forEntries($activity, $entries),
        ]);
    }

    public function update(Request $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $course);

        $total = (float) $activity->total_marks;
        $validated = $request->validate([
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:'.$total],
        ], [
            'marks.*.max' => 'Marks can be at most '.CourseAssessment::number($total).'.',
            'marks.*.numeric' => 'Enter a number.',
        ]);

        $saved = $this->marks->recordGrid($activity, $validated['marks'] ?? [], $request->user());

        return redirect()->route('instructor.courses.activities.marks', [$course, $activity])
            ->with('success', "Marks saved for “{$activity->title}”: ".trans_choice('{0} no students|{1} 1 student|[2,*] :count students', $saved).'.');
    }

    public function import(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $request->validateWithBag('marksImport', [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
            'create_missing' => ['boolean'],
        ], ['file.mimes' => 'Upload a CSV file (in Excel: File > Save As > CSV).']);

        $result = $this->marks->import($course, $request->file('file'), $request->boolean('create_missing'), $request->user());
        $summary = trans_choice('{0} No marks|{1} 1 mark|[2,*] :count marks', $result['marks']).' imported'
            .($result['columns'] !== [] ? ' for '.implode(', ', array_unique($result['columns'])) : '')
            .($result['created'] !== [] ? '. New activities: '.implode(', ', $result['created']) : '').'.';

        return redirect()->route('instructor.courses.activities.index', $course)
            ->with($result['errors'] === [] ? 'success' : 'warning', $summary)
            ->with('importErrors', $result['errors']);
    }
}
