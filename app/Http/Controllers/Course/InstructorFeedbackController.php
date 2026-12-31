<?php

namespace App\Http\Controllers\Course;

use App\Enums\NotificationKind;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\FeedbackCollector;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio > Feedback: opens and closes the feedback form, gives the link for students without an account, and
 * shows the results without names (admins see those in Admin\FeedbackController).
 */
class InstructorFeedbackController extends Controller
{
    public function __construct(private readonly FeedbackCollector $feedback, private readonly Notifier $notifier) {}

    public function show(Course $course): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.feedback', [
            'course' => $course,
            'canEdit' => Gate::allows('update', $course),
            'studentsCount' => $course->approvedStudentsCount(),
            'answersCount' => $course->feedback()->count(),
            'linkAnswersCount' => $course->feedback()->where('is_from_link', true)->count(),
            'hasRoster' => $course->rosterEntries()->exists(),
            'isLinkOpen' => $this->feedback->isLinkOpen($course),
            'summary' => $this->feedback->summary($course),
        ]);
    }

    public function open(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        if (! $course->isListed()) {
            return $this->back($course)->with('error', 'Feedback can be opened once the course is approved and listed.');
        }

        $this->saveSettings($request, $course);
        $course->forceFill(['feedback_open' => true, 'feedback_token' => $course->feedback_token ?? Str::random(32)])->save();

        if ($request->boolean('notify_students')) {
            $this->notifier->courseChanged(
                $course,
                NotificationKind::FeedbackRequested,
                "Share your feedback on “{$course->title}”",
                'It takes about 3 minutes. Your instructor sees the answers without names.',
                route: 'classroom.feedback',
            );
        }

        return $this->back($course)->with('success', $request->boolean('notify_students') ? 'Feedback is open and your students are notified.' : 'Feedback is open.');
    }

    public function close(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $course->forceFill(['feedback_open' => false])->save();

        return $this->back($course)->with('success', 'Feedback is closed. The answers so far are kept.');
    }

    public function updateSettings(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->saveSettings($request, $course);

        return $this->back($course)->with('success', 'The settings are saved.');
    }

    /**
     * Who may use the link for students without an account: a university domain, only students on the roster, or both.
     * With neither, the link stays off.
     */
    private function saveSettings(Request $request, Course $course): void
    {
        $request->merge(['feedback_email_domain' => Str::lower(ltrim(trim((string) $request->input('feedback_email_domain')), '@')) ?: null]);
        $validated = $request->validate([
            'feedback_email_domain' => ['nullable', 'string', 'max:100', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/'],
            'feedback_roster_only' => ['boolean'],
        ], ['feedback_email_domain.regex' => 'Enter a domain such as pucit.edu.pk.']);

        $course->forceFill([
            'feedback_email_domain' => $validated['feedback_email_domain'],
            'feedback_roster_only' => $request->boolean('feedback_roster_only') && ! $course->isSelfPaced(),
        ])->save();
    }

    private function back(Course $course): RedirectResponse
    {
        return redirect()->route('instructor.courses.feedback', $course);
    }
}
