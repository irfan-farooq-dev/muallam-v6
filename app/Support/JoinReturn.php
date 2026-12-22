<?php

namespace App\Support;

use App\Models\Course\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The course page a visitor came from, so signing up, verifying the email and signing in bring them back to join
 * the course. Kept in the session, and in the (signed) verification link for people who open it in another browser.
 */
class JoinReturn
{
    private const SESSION_KEY = 'join_return';

    /**
     * Remembers a course page opened by someone who can't join yet: a guest, or a member with an unverified email.
     */
    public static function remember(Request $request, Course $course): void
    {
        if ($request->user()?->hasVerifiedEmail() || ! $course->acceptsEnrollments()) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, route('courses.show', array_filter([
            'course' => $course,
            'code' => $request->session()->get('course_access.'.$course->getKey()),
            'promo' => Str::limit((string) $request->query('promo'), 30, ''),
        ]), absolute: false));
    }

    /**
     * The remembered course page, or the classroom page a guest was asked to sign in for; null when neither.
     */
    public static function path(): ?string
    {
        $intended = parse_url((string) session('url.intended'));

        return self::safe(session(self::SESSION_KEY))
            ?? self::safe(($intended['path'] ?? '').(isset($intended['query']) ? '?'.$intended['query'] : ''));
    }

    public static function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    /**
     * Only this site's course pages are ever returned to.
     */
    public static function safe(mixed $path): ?string
    {
        return is_string($path) && preg_match('#^/courses/[A-Za-z0-9]#', $path) === 1 ? $path : null;
    }
}
