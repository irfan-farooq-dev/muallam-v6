<?php

namespace App\Services\Course;

use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The classes a member most likely signed up for but hasn't joined: their email (or the roll number in it) is on a
 * roster, or it is at the university email domain set for the course. Shown on the dashboard and My learning, and
 * opened after they verify their email.
 *
 * Anyone can sign up with someone else's address, so callers must not name a course before the email is verified.
 */
class SuggestedCourses
{
    public function __construct(private CourseRoster $roster) {}

    /**
     * Courses they can join now: those with them on the roster first, then the newest.
     *
     * @return Collection<int, array{course: Course, onRoster: bool, url: string}>
     */
    public function for(User $user): Collection
    {
        $email = (string) CourseRosterEntry::normalizeEmail($user->email);

        return $this->candidates($user, $email)
            ->map(fn (Course $course): ?array => $this->match($course, $user, $email))
            ->filter()
            ->sortByDesc('onRoster')
            ->values();
    }

    /**
     * The course page to open after the email is verified, or null without a match.
     */
    public function urlFor(User $user): ?string
    {
        return $this->for($user)->first()['url'] ?? null;
    }

    /**
     * @return Collection<int, Course>
     */
    private function candidates(User $user, string $email): Collection
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $rollNumber = mb_strtoupper((string) preg_replace('/[^a-z0-9]/', '', $name));
        $labels = explode('.', $domain);
        // "student.pucit.edu.pk" also counts as "pucit.edu.pk" and "edu.pk".
        $domains = array_map(fn (int $start): string => implode('.', array_slice($labels, $start)), array_keys($labels));

        return Course::query()
            ->where(fn (Builder $query) => $query->where('status', CourseStatus::Enrolling)
                ->orWhere(fn (Builder $started) => $started->where('status', CourseStatus::InProgress)
                    ->where(fn (Builder $open) => $open->where('allows_late_joining', true)->orWhere('delivery_mode', CourseDeliveryMode::SelfPaced))))
            ->where('instructor_id', '!=', $user->getKey())
            // Also not for students who left, or whose request was turned down.
            ->whereDoesntHave('enrollments', fn (Builder $query) => $query->whereBelongsTo($user))
            ->where(fn (Builder $query) => $query->whereIn('join_email_domain', $domains)
                ->orWhereHas('rosterEntries', fn (Builder $entries) => $entries->where('email', $email)
                    ->orWhereRaw("replace(replace(replace(roll_number, '-', ''), '/', ''), '_', '') = ?", [$rollNumber])))
            ->with('instructor:id,name')
            ->latest('id')
            ->get()
            ->toBase();
    }

    /**
     * @return array{course: Course, onRoster: bool, url: string}|null
     */
    private function match(Course $course, User $user, string $email): ?array
    {
        $entry = $this->roster->entryForEmail($course, $email, $course->rosterEntries()->get());

        // Dropped, or already in the class with another account.
        if ($entry !== null && ($entry->isDropped() || ($entry->user_id !== null && $entry->user_id !== $user->getKey()))) {
            return null;
        }

        // Teachers have university emails too.
        $isInDomain = $course->join_email_domain !== null && Course::emailIsInDomain($email, $course->join_email_domain)
            && ! $user->teachesCourses() && ! $user->isAdmin();

        if (($entry === null && ! $isInDomain) || Gate::forUser($user)->denies('enroll', $course) || $course->joinBlockedReason($user) !== null) {
            return null;
        }

        return [
            'course' => $course,
            'onRoster' => $entry !== null,
            // The join link, so an invite-only class opens with its code filled in.
            'url' => ($course->joinUrl() ?? route('courses.show', $course)).'#enrol',
        ];
    }
}
