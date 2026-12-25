<?php

use App\Enums\ThemePreference;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\RecordLastSeen;
use App\Http\Middleware\RedirectIndexPhp;
use App\Http\Middleware\SignOutDeactivatedUsers;
use App\Http\Middleware\ViewAsMember;
use App\Models\Course\Course;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RedirectIndexPhp::class);

        $middleware->web(append: [
            SignOutDeactivatedUsers::class,
            // Before anything that writes: an admin viewing the site as a member changes nothing.
            ViewAsMember::class,
            RecordLastSeen::class,
        ]);

        // The theme cookie is read and written by JavaScript (public/js/theme.js), so it stays plain text.
        $middleware->encryptCookies(except: [ThemePreference::COOKIE]);

        // Stripe signs its webhook calls instead (checked in StripeWebhookController).
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A classroom page opened by someone who isn't in the course: how to join, instead of "Access denied".
        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            $course = $request->route('course');

            if ($request->expectsJson() || ! $request->isMethod('GET') || ! $request->routeIs('classroom.*')
                || ! $course instanceof Course || ! $course->isListed() || $request->user()?->can('accessClassroom', $course) !== false) {
                return null;
            }

            return response()->view('courses.not-joined', [
                'course' => $course,
                'status' => $course->enrollments()->whereBelongsTo($request->user())->first()?->status,
                // An invite-only course isn't named to people who haven't been invited.
                'isInvited' => $course->isOpenTo($request->user()),
                // Filled in only for someone who opened the join link in this browser.
                'joinCode' => (string) $request->session()->get('course_access.'.$course->getKey()),
                'canEnroll' => $request->user()->can('enroll', $course),
                'joinBlocked' => $course->joinBlockedReason($request->user()),
            ], 403);
        });
    })->create();
