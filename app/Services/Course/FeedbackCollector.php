<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseFeedback;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Takes in course feedback, once per student, and sums it up for the instructor without saying who sent it.
 */
class FeedbackCollector
{
    /**
     * Results stay closed until this many students answered, so a single answer can't be guessed.
     */
    public const MINIMUM_ANSWERS = 3;

    public function __construct(private readonly CourseRoster $roster) {}

    public function isOpen(Course $course): bool
    {
        return $course->feedback_open && $course->isListed();
    }

    /**
     * The link for students without an account also needs a limit on who may use it.
     */
    public function isLinkOpen(Course $course): bool
    {
        return $this->isOpen($course) && ($course->feedback_email_domain !== null || $course->feedback_roster_only);
    }

    public function hasAnswered(Course $course, User $user): bool
    {
        return $this->hasAnsweredAs($course, $this->respondentForUser($course, $user));
    }

    /**
     * Also matches the account and the email, for a student who signed up or was added to the roster after answering.
     *
     * @param  array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}  $respondent
     */
    public function hasAnsweredAs(Course $course, array $respondent): bool
    {
        $emails = array_filter([$respondent['email'], $respondent['user_id'] === null ? null : User::query()->whereKey($respondent['user_id'])->value('email')]);

        return $course->feedback()->where(fn (Builder $match) => $match
            ->where('respondent_key', $respondent['respondent_key'])
            ->when($respondent['user_id'] !== null, fn (Builder $query) => $query->orWhere('user_id', $respondent['user_id']))
            ->when($emails !== [], fn (Builder $query) => $query->orWhereIn('email', $emails)))->exists();
    }

    /**
     * Whether the member is a student of the course who can still answer.
     */
    public function isWaitingFor(Course $course, User $user): bool
    {
        return $this->isOpen($course) && $course->isEnrolledBy($user) && ! $this->hasAnswered($course, $user);
    }

    /**
     * An enrolled member. On a roster, the roster row counts: answering with the account and again by university
     * email is the same student.
     *
     * @return array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}
     */
    public function respondentForUser(Course $course, User $user): array
    {
        $entry = $course->rosterEntries()->whereBelongsTo($user)->first()
            ?? $this->roster->entryForEmail($course, $user->email, $course->rosterEntries()->whereNull('user_id')->whereNull('dropped_on')->get());

        return $this->respondent($entry, $user->getKey(), null);
    }

    /**
     * Someone who proved that the email is theirs, or null when it isn't allowed to answer.
     *
     * @return array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}|null
     */
    public function respondentForEmail(Course $course, string $email): ?array
    {
        if ($this->emailRefusedReason($course, $email) !== null) {
            return null;
        }

        $member = $this->memberWithEmail($course, $email);

        if ($member !== null) {
            return [...$this->respondentForUser($course, $member), 'email' => $email];
        }

        $entry = $this->rosterEntryFor($course, $email);

        return $this->respondent($entry, $entry?->user_id, $email);
    }

    public function emailRefusedReason(Course $course, string $email): ?string
    {
        if ($course->feedback_email_domain !== null && ! Course::emailIsInDomain($email, $course->feedback_email_domain)) {
            return "Use your {$course->feedback_email_domain} email address.";
        }

        if ($course->feedback_roster_only && $this->rosterEntryFor($course, $email) === null
            && (($member = $this->memberWithEmail($course, $email)) === null || ! $course->rosterEntries()->whereBelongsTo($member)->whereNull('dropped_on')->exists())) {
            return 'This email is not on the class list. Check the spelling, or ask your instructor.';
        }

        return null;
    }

    /**
     * False when this student had already answered.
     *
     * @param  array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}  $respondent
     * @param  array<string, int|string>  $answers
     */
    public function save(Course $course, array $respondent, array $answers, bool $isFromLink = false): bool
    {
        if ($this->hasAnsweredAs($course, $respondent)) {
            return false;
        }

        try {
            $course->feedback()->create([...$respondent, 'answers' => $answers, 'is_from_link' => $isFromLink]);
        } catch (UniqueConstraintViolationException) {
            // Sent twice at the same moment.
            return false;
        }

        return true;
    }

    /**
     * Null until enough students answered.
     *
     * @return array{overall: array{average: float|null, count: int, spread: array<int, int>}, ratings: array<string, array<string, array{label: string, average: float|null, count: int, spread: array<int, int>}>>, choices: array<string, array{label: string, count: int, options: array<string, int>}>, texts: array<string, array{label: string, answers: list<string>}>}|null
     */
    public function summary(Course $course): ?array
    {
        // Ids are random, so this order says nothing about who answered when.
        $answers = $course->feedback()->orderBy('id')->get()->map(fn (CourseFeedback $feedback): array => $feedback->answers)->toBase();

        if ($answers->count() < self::MINIMUM_ANSWERS) {
            return null;
        }

        return [
            'overall' => $this->rating($answers, 'overall'),
            'ratings' => array_map(
                fn (array $statements): array => collect($statements)->map(fn (string $label, string $key): array => ['label' => $label, ...$this->rating($answers, $key)])->all(),
                FeedbackQuestions::RATINGS,
            ),
            'choices' => collect(FeedbackQuestions::CHOICES)->map(function (array $question, string $key) use ($answers): array {
                $given = $answers->pluck($key)->filter()->countBy();

                return [
                    'label' => $question['label'],
                    'count' => $given->sum(),
                    'options' => collect($question['options'])->mapWithKeys(fn (string $label, string $option): array => [$label => (int) $given->get($option, 0)])->all(),
                ];
            })->all(),
            'texts' => collect(FeedbackQuestions::TEXTS)->map(fn (string $label, string $key): array => [
                'label' => $label,
                'answers' => $answers->pluck($key)->filter()->values()->all(),
            ])->all(),
        ];
    }

    /**
     * @param  Collection<int, array<string, int|string>>  $answers
     * @return array{average: float|null, count: int, spread: array<int, int>}
     */
    private function rating(Collection $answers, string $key): array
    {
        $given = $answers->pluck($key)->filter();
        $counts = $given->countBy();

        return [
            'average' => $given->isEmpty() ? null : round((float) $given->avg(), 1),
            'count' => $given->count(),
            'spread' => collect(range(5, 1))->mapWithKeys(fn (int $score): array => [$score => (int) $counts->get($score, 0)])->all(),
        ];
    }

    /**
     * @return array{respondent_key: string, user_id: int|null, course_roster_entry_id: int|null, email: string|null}
     */
    private function respondent(?CourseRosterEntry $entry, ?int $userId, ?string $email): array
    {
        return [
            'respondent_key' => match (true) {
                $entry !== null => 'roster:'.$entry->getKey(),
                $userId !== null => 'user:'.$userId,
                default => 'email:'.$email,
            },
            'user_id' => $userId,
            'course_roster_entry_id' => $entry?->getKey(),
            'email' => $email,
        ];
    }

    private function rosterEntryFor(Course $course, string $email): ?CourseRosterEntry
    {
        return $this->roster->entryForEmail($course, $email, $course->rosterEntries()->whereNull('dropped_on')->get());
    }

    private function memberWithEmail(Course $course, string $email): ?User
    {
        $member = User::query()->where('email', $email)->first();

        return $course->isEnrolledBy($member) ? $member : null;
    }
}
