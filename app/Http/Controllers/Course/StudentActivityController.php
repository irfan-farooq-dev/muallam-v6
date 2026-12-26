<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\SubmissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SubmitActivityRequest;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Services\Course\ActivityDetails;
use App\Services\Course\CourseFiles;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The classroom side of activities: reading one, handing in work (text and/or a private file), seeing the grade.
 */
class StudentActivityController extends Controller
{
    public function __construct(private CourseFiles $files, private Notifier $notifier) {}

    public function show(Request $request, Course $course, CourseActivity $activity, ActivityDetails $details): View
    {
        Gate::authorize('viewActivity', [$course, $activity]);

        return view('courses.activity', [
            'course' => $course->load('instructor'),
            'activity' => $activity->load(['post', 'section:id,title']),
            'submission' => $activity->submissions()->whereBelongsTo($request->user())->first()?->forStudent($activity),
            'details' => $details->for($course, $activity, $request->user()),
            'canSubmit' => $request->user()->can('submitActivity', [$course, $activity]),
            'canManage' => $request->user()->can('manage', $course),
        ]);
    }

    public function submit(SubmitActivityRequest $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        $submission = $activity->submissions()->whereBelongsTo($request->user())->first() ?? new ActivitySubmission;
        $oldFile = $submission->file_path;
        $isResubmission = $submission->exists;

        $submission->forceFill([
            'course_activity_id' => $activity->getKey(),
            'user_id' => $request->user()->getKey(),
            'submission_text' => $request->validated('submission_text'),
            'status' => $activity->isPastDue() ? SubmissionStatus::Late : SubmissionStatus::Submitted,
            'submitted_at' => now(),
            'is_absent' => false,
        ]);

        if ($request->boolean('remove_file') || $request->hasFile('file')) {
            $submission->forceFill(['file_path' => null, 'original_name' => null, 'mime_type' => null]);
        }

        if ($request->hasFile('file')) {
            $submission->forceFill($this->files->storeSubmission($course, $request->file('file')));
        }

        $submission->save();

        if ($oldFile !== null && $oldFile !== $submission->file_path) {
            $this->files->delete([$oldFile]);
        }

        $this->notifier->submissionReceived($submission);

        return redirect()->route('classroom.activities.show', [$course, $activity])->with('success', match (true) {
            $submission->status === SubmissionStatus::Late => 'Handed in late. Your instructor can see when it arrived.',
            $isResubmission => 'Your work was updated.',
            default => 'Handed in. You can change it until it is graded.',
        });
    }

    /**
     * The file the instructor attached to the activity.
     */
    public function attachment(Course $course, CourseActivity $activity): StreamedResponse
    {
        abort_unless(auth()->user()?->can('viewActivity', [$course, $activity]), 404);

        return $this->files->download($activity->attachment_path, $activity->attachment_name);
    }

    /**
     * A handed-in file: for the student who handed it in, the instructor and admins.
     */
    public function submissionFile(Course $course, CourseActivity $activity, ActivitySubmission $submission): StreamedResponse
    {
        $user = auth()->user();
        abort_unless($user !== null && ($submission->user_id === $user->getKey() || $user->can('manage', $course)), 404);

        return $this->files->download($submission->file_path, $submission->original_name);
    }
}
