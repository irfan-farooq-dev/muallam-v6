<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use App\Notifications\CourseFeedbackLink;
use App\Services\Course\FeedbackCollector;
use App\Services\Course\FeedbackQuestions;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * The feedback form, once per student: in the classroom for enrolled students, and for students without an account
 * through the class link, which emails a personal link to their university address. The instructor sees a preview.
 */
class CourseFeedbackController extends Controller
{
    public const LINK_DAYS = 7;

    private const EMAILS_PER_ADDRESS = 3;

    public function __construct(private readonly FeedbackCollector $feedback) {}

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('accessClassroom', $course);

        return $this->form($course, route('classroom.feedback.store', $course), match (true) {
            ! $course->isEnrolledBy($request->user()) => 'preview',
            $this->feedback->hasAnswered($course, $request->user()) => 'sent',
            ! $this->feedback->isOpen($course) => 'closed',
            default => 'open',
        });
    }

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($course->isEnrolledBy($request->user()), 403);

        return $this->save($request, $course, $this->feedback->respondentForUser($course, $request->user()), route('classroom.feedback', $course));
    }

    /**
     * The class link: asks for the student's email.
     */
    public function showLink(Request $request, string $token): View|RedirectResponse
    {
        $course = $this->courseOf($token);

        if ($request->user() !== null && $this->feedback->isOpen($course) && $course->isEnrolledBy($request->user())) {
            return redirect()->route('classroom.feedback', $course);
        }

        return view('courses.feedback-email', ['course' => $course, 'isOpen' => $this->feedback->isLinkOpen($course)]);
    }

    /**
     * Emails the personal link. The answer is the same for someone who has already answered, so nobody can use this
     * page to find out who did.
     */
    public function emailLink(Request $request, string $token): RedirectResponse
    {
        $course = $this->courseOf($token);
        $page = redirect()->route('feedback.show', $token);

        if (! $this->feedback->isLinkOpen($course)) {
            return $page->with('error', 'Feedback for this course is closed.');
        }

        $email = (string) CourseRosterEntry::normalizeEmail($request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']])['email']);

        if (($reason = $this->feedback->emailRefusedReason($course, $email)) !== null) {
            return $page->withInput()->withErrors(['email' => $reason]);
        }

        $limit = 'course-feedback:'.$course->getKey().':'.$email;

        if (RateLimiter::tooManyAttempts($limit, self::EMAILS_PER_ADDRESS)) {
            return $page->withInput()->withErrors(['email' => 'We have already emailed you the link. Check your inbox and spam folder, or try again in an hour.']);
        }

        RateLimiter::hit($limit, 3600);

        try {
            Notification::route('mail', $email)->notify(new CourseFeedbackLink($course, $this->personalUrl($course, $email), self::LINK_DAYS));
        } catch (\Throwable $exception) {
            report($exception);

            return $page->withInput()->withErrors(['email' => "We couldn't send the email just now. Please try again in a few minutes."]);
        }

        return $page->with('success', "We've emailed your personal link to {$email}. Open it to give your feedback. If you don't see it, check your spam folder.");
    }

    public function showPersonal(Request $request, string $token): View|RedirectResponse
    {
        $course = $this->courseOf($token);
        $respondent = $this->respondentOf($request, $course);

        if ($respondent === null) {
            return $this->expired($token);
        }

        return $this->form($course, $request->fullUrl(), match (true) {
            $this->feedback->hasAnsweredAs($course, $respondent) => 'sent',
            ! $this->feedback->isLinkOpen($course) => 'closed',
            default => 'open',
        }, isLink: true);
    }

    public function storePersonal(Request $request, string $token): RedirectResponse
    {
        $course = $this->courseOf($token);
        $respondent = $this->respondentOf($request, $course);

        return $respondent === null ? $this->expired($token) : $this->save($request, $course, $respondent, $request->fullUrl(), isFromLink: true);
    }

    private function form(Course $course, string $action, string $state, bool $isLink = false): View
    {
        return view('courses.feedback', ['course' => $course, 'action' => $action, 'state' => $state, 'isLink' => $isLink]);
    }

    /**
     * @param  array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}  $respondent
     */
    private function save(Request $request, Course $course, array $respondent, string $page, bool $isFromLink = false): RedirectResponse
    {
        if (! ($isFromLink ? $this->feedback->isLinkOpen($course) : $this->feedback->isOpen($course))) {
            return redirect()->to($page)->with('error', 'Feedback for this course is closed.');
        }

        $answers = FeedbackQuestions::clean($request->validate(FeedbackQuestions::rules(), FeedbackQuestions::messages())['answers']);
        $isSaved = $this->feedback->save($course, $respondent, $answers, $isFromLink);

        return redirect()->to($page)->with($isSaved ? 'success' : 'error', $isSaved ? 'Thank you! Your feedback is sent.' : 'You have already sent your feedback.');
    }

    private function personalUrl(Course $course, string $email): string
    {
        return URL::temporarySignedRoute('feedback.personal', now()->addDays(self::LINK_DAYS), [
            'token' => $course->feedback_token,
            'student' => Crypt::encryptString($email),
        ]);
    }

    /**
     * The student a personal link belongs to; null when it expired, was changed, or the email may not answer (any more).
     *
     * @return array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}|null
     */
    private function respondentOf(Request $request, Course $course): ?array
    {
        if (! $request->hasValidSignature()) {
            return null;
        }

        try {
            return $this->feedback->respondentForEmail($course, Crypt::decryptString((string) $request->query('student')));
        } catch (DecryptException) {
            return null;
        }
    }

    private function expired(string $token): RedirectResponse
    {
        return redirect()->route('feedback.show', $token)->with('error', 'This personal link has expired or is not valid. Enter your email to get a new one.');
    }

    private function courseOf(string $token): Course
    {
        return Course::query()->with('instructor:id,name')->where('feedback_token', $token)->firstOrFail();
    }
}
