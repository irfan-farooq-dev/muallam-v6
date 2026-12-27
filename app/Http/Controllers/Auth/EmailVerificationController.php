<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Course\SuggestedCourses;
use App\Support\JoinReturn;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function __construct(private SuggestedCourses $suggestions) {}

    /**
     * "Check your inbox" page for signed-in users who have not verified yet.
     */
    public function notice(Request $request): RedirectResponse|View
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-email', ['joinsCourse' => JoinReturn::path() !== null || $this->suggestions->for($request->user())->isNotEmpty()]);
    }

    /**
     * The link from the email. EmailVerificationRequest checks the signature, expiry and that it belongs to this user.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        // Signed up to join a course: back to its page (the link carries it, for people who open it in another browser).
        // Otherwise the class their email belongs to, if any.
        $joinPath = JoinReturn::safe($request->query('next')) ?? JoinReturn::path() ?? $this->suggestions->urlFor($request->user());
        JoinReturn::forget();
        $next = redirect()->to($joinPath ?? route('dashboard'));

        if ($request->user()->hasVerifiedEmail()) {
            return $next->with('info', 'Your email address is already verified.');
        }

        $request->fulfill();

        return $next->with('success', 'Thanks! Your email address is now verified.'.($joinPath !== null ? ' One more step: join the course.' : ''));
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard')->with('info', 'Your email address is already verified.');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', "A new verification link has been sent to {$request->user()->email}.");
    }
}
