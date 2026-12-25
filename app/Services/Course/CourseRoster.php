<?php

namespace App\Services\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Support\CsvFile;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A university class's roster: importing the university's list (CSV), linking rows to the members who join, and
 * dropping students.
 */
class CourseRoster
{
    public const IMPORT_ROWS_MAX = 1000;

    /**
     * Links a joining student to their roster row: the row with their email, or with the roll number their
     * university email starts with. Rows that are already someone else's stay as they are.
     */
    public function linkEnrollment(CourseEnrollment $enrollment): void
    {
        if ($enrollment->user === null || in_array($enrollment->status, [EnrollmentStatus::Rejected, EnrollmentStatus::Cancelled], true)
            || CourseRosterEntry::query()->where('course_id', $enrollment->course_id)->where('user_id', $enrollment->user_id)->exists()) {
            return;
        }

        $this->entryForEmail($enrollment->course, $enrollment->user->email, $enrollment->course->rosterEntries()->whereNull('user_id')->get())
            ?->forceFill(['user_id' => $enrollment->user_id])->save();
    }

    /**
     * Links every enrolled member who isn't matched yet, by email first and then by roll number.
     */
    public function linkAll(Course $course): int
    {
        $members = $course->enrollments()
            ->whereNotIn('status', [EnrollmentStatus::Rejected, EnrollmentStatus::Cancelled])
            ->whereNotIn('user_id', $course->rosterEntries()->whereNotNull('user_id')->select('user_id'))
            ->with('user:id,email')
            ->get()
            ->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->user !== null);

        if ($members->isEmpty()) {
            return 0;
        }

        $entries = $course->rosterEntries()->whereNull('user_id')->get()->keyBy('id');
        $linked = 0;

        // Emails on the list go first, so a roll number never takes a row that is someone's by email.
        foreach ([false, true] as $byRollNumber) {
            foreach ($members as $key => $enrollment) {
                $entry = $this->entryForEmail($course, $enrollment->user->email, $entries, $byRollNumber);

                if ($entry !== null) {
                    $entry->forceFill(['user_id' => $enrollment->user_id])->save();
                    $entries->forget($entry->id);
                    $members->forget($key);
                    $linked++;
                }
            }
        }

        return $linked;
    }

    /**
     * The roster row of an email address: the row with that email or, for a university email such as
     * bitf23m001@pucit.edu.pk, the row with roll number BITF23M001.
     *
     * @param  Collection<int, CourseRosterEntry>  $entries
     */
    public function entryForEmail(Course $course, string $email, Collection $entries, bool $byRollNumber = true): ?CourseRosterEntry
    {
        $email = (string) CourseRosterEntry::normalizeEmail($email);
        $entry = $entries->first(fn (CourseRosterEntry $entry): bool => $entry->email !== null && $entry->email === $email);

        if ($entry !== null || ! $byRollNumber || ! $this->isUniversityEmail($course, $email)) {
            return $entry;
        }

        $plain = fn (string $rollNumber): string => (string) preg_replace('/[^A-Z0-9]/', '', CourseRosterEntry::normalizeRollNumber($rollNumber));
        $rollNumber = $plain(strstr($email, '@', true) ?: '');

        return $rollNumber === '' ? null : $entries->first(fn (CourseRosterEntry $entry): bool => $plain($entry->roll_number) === $rollNumber);
    }

    /**
     * Anyone can open a Gmail address with a student's roll number, so roll numbers are only read from the
     * course's university domain or, when none is set, from academic domains (.edu, .edu.pk, .ac.uk).
     */
    private function isUniversityEmail(Course $course, string $email): bool
    {
        return $course->join_email_domain !== null
            ? Course::emailIsInDomain($email, $course->join_email_domain)
            : preg_match('/@([a-z0-9-]+\.)+(edu|edu\.[a-z]{2}|ac\.[a-z]{2})$/', $email) === 1;
    }

    /**
     * The instructor adds a member to the class by their account email, whatever the joining limits. With a roll
     * number they are also put on the roster: on that row, or on a new one.
     *
     * @throws ValidationException
     */
    public function addMember(Course $course, User $member, ?string $rollNumber, User $by): CourseEnrollment
    {
        return DB::transaction(function () use ($course, $member, $rollNumber, $by): CourseEnrollment {
            $enrollment = $course->enrollments()->whereBelongsTo($member)->first() ?? new CourseEnrollment;

            if ($enrollment->status !== EnrollmentStatus::Approved) {
                if ($course->isFull()) {
                    throw ValidationException::withMessages(['member_email' => 'The course is full. Raise the maximum number of students first.'])->errorBag('member');
                }

                $enrollment->forceFill([
                    'course_id' => $course->getKey(),
                    'user_id' => $member->getKey(),
                    'status' => EnrollmentStatus::Approved,
                    'fee_paid' => $enrollment->fee_paid ?? 0,
                    'note' => null,
                    'approved_at' => now(),
                    'approved_by' => $by->getKey(),
                ])->save();
            }

            $current = $course->rosterEntries()->where('user_id', $member->getKey())->first();

            if ($rollNumber === null || $current?->roll_number === $rollNumber) {
                return $enrollment;
            }

            $entry = $course->rosterEntries()->where('roll_number', $rollNumber)->first();

            if ($current !== null || ($entry !== null && $entry->user_id !== null)) {
                throw ValidationException::withMessages(['member_roll_number' => $current !== null
                    ? "{$member->name} is already on the roster as {$current->roll_number}."
                    : "{$rollNumber} is already matched to another member."])->errorBag('member');
            }

            if ($entry === null) {
                $entry = $course->rosterEntries()->make(['roll_number' => $rollNumber, 'name' => mb_substr($member->name, 0, CourseRosterEntry::NAME_MAX)]);
            }

            $entry->forceFill(['user_id' => $member->getKey()])->save();

            return $enrollment;
        });
    }

    /**
     * The roster row each unmatched member most likely is, by name (only fairly close matches; each row offered once).
     *
     * @param  Collection<int, CourseEnrollment>  $members
     * @param  Collection<int, CourseRosterEntry>  $entries
     * @return array<int, int> user id => roster entry id
     */
    public function suggestMatches(Collection $members, Collection $entries): array
    {
        $normalize = fn (string $name): string => trim((string) preg_replace('/[^A-Z ]+/', '', mb_strtoupper(preg_replace('/\s+/', ' ', $name))));
        $pairs = [];

        foreach ($members as $member) {
            foreach ($entries as $entry) {
                similar_text($normalize((string) $member->user?->name), $normalize($entry->name), $percent);

                if ($percent >= 70) {
                    $pairs[] = [$percent, $member->user_id, $entry->id];
                }
            }
        }

        usort($pairs, fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $suggestions = [];

        foreach ($pairs as [, $userId, $entryId]) {
            if (! isset($suggestions[$userId]) && ! in_array($entryId, $suggestions, true)) {
                $suggestions[$userId] = $entryId;
            }
        }

        return $suggestions;
    }

    /**
     * Adds or updates students from a CSV (Excel: "Save as CSV"). Columns are found by their headings (roll no,
     * name, email; Sr. No. and others are ignored); without headings the columns are roll number, name, email.
     * Rows are matched by roll number; students missing from the file are left as they are.
     *
     * @return array{added: int, updated: int, unchanged: int, errors: list<string>}
     */
    public function import(Course $course, UploadedFile $file): array
    {
        $result = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
        $rows = CsvFile::read($file->getRealPath());

        if ($rows === []) {
            $result['errors'][] = 'The file is empty.';

            return $result;
        }

        [$columns, $firstDataLine] = $this->columns($rows[0]);

        if ($columns['roll'] === null || $columns['name'] === null) {
            $result['errors'][] = 'Could not find the "Roll No" and "Name" columns. Put them in the first row, or use the columns roll number, name, email.';

            return $result;
        }

        $existing = $course->rosterEntries()->get()->keyBy('roll_number');
        $seenRolls = [];
        $seenEmails = [];

        DB::transaction(function () use ($course, $rows, $columns, $firstDataLine, $existing, &$seenRolls, &$seenEmails, &$result): void {
            foreach (array_slice($rows, $firstDataLine, self::IMPORT_ROWS_MAX, true) as $index => $row) {
                $line = $index + 1;
                $roll = CourseRosterEntry::normalizeRollNumber((string) ($row[$columns['roll']] ?? ''));
                $name = trim((string) preg_replace('/\s+/', ' ', (string) ($row[$columns['name']] ?? '')));
                $email = $columns['email'] !== null ? CourseRosterEntry::normalizeEmail($row[$columns['email']] ?? null) : null;

                if ($roll === '' && $name === '' && $email === null) {
                    continue;
                }

                $error = match (true) {
                    $roll === '' => 'no roll number',
                    mb_strlen($roll) > CourseRosterEntry::ROLL_NUMBER_MAX => 'the roll number is too long',
                    $name === '' => 'no name',
                    mb_strlen($name) > CourseRosterEntry::NAME_MAX => 'the name is too long',
                    $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false => "\"{$email}\" is not an email address",
                    isset($seenRolls[$roll]) => "roll number {$roll} is also on line {$seenRolls[$roll]}",
                    $email !== null && isset($seenEmails[$email]) => "{$email} is also on line {$seenEmails[$email]}",
                    default => null,
                };

                if ($error !== null) {
                    $result['errors'][] = "Line {$line}: {$error}.";

                    continue;
                }

                $seenRolls[$roll] = $line;

                if ($email !== null) {
                    $seenEmails[$email] = $line;
                }

                $entry = $existing->get($roll) ?? new CourseRosterEntry(['roll_number' => $roll]);
                $entry->fill(['name' => $name, 'email' => $email ?? $entry->email]);

                if (! $entry->exists) {
                    $entry->course()->associate($course);
                    $entry->save();
                    $result['added']++;
                } elseif ($entry->isDirty()) {
                    // A changed email unlinks the old account; linkAll() finds the right one.
                    if ($entry->isDirty('email')) {
                        $entry->user_id = null;
                    }

                    $entry->save();
                    $result['updated']++;
                } else {
                    $result['unchanged']++;
                }
            }
        });

        if (count($rows) - $firstDataLine > self::IMPORT_ROWS_MAX) {
            $result['errors'][] = 'Only the first '.self::IMPORT_ROWS_MAX.' students were read.';
        }

        $this->linkAll($course);

        return $result;
    }

    /**
     * Puts students on the roster (those already on it stay as they are) and links the ones who joined.
     *
     * @param  array<string, array{name: string, email: string|null}>  $students  by roll number
     */
    public function addStudents(Course $course, array $students): int
    {
        $existing = $course->rosterEntries()->pluck('roll_number')->all();
        $emails = $course->rosterEntries()->whereNotNull('email')->pluck('email')->all();
        $added = 0;

        foreach ($students as $rollNumber => $student) {
            if (in_array((string) $rollNumber, $existing, true)) {
                continue;
            }

            $course->rosterEntries()->create([
                'roll_number' => (string) $rollNumber,
                'name' => $student['name'],
                'email' => in_array($student['email'], $emails, true) ? null : $student['email'],
            ]);
            $added++;
        }

        if ($added > 0) {
            $this->linkAll($course);
        }

        return $added;
    }

    /**
     * Makes the university email of a roll number (BSEF22M014 → bsef22m014@pucit.edu.pk), at the course's university
     * domain or else the one most of its students, or its instructor, use. Null when there is none, or it is taken.
     *
     * @return Closure(string): ?string
     */
    public function universityEmails(Course $course): Closure
    {
        $entries = $course->rosterEntries()->with('user:id,email')->get();
        $taken = $entries->pluck('email')->filter()->all();
        $domain = $course->join_email_domain
            ?? $entries->flatMap(fn (CourseRosterEntry $entry): array => array_unique(array_filter([$entry->email, CourseRosterEntry::normalizeEmail($entry->user?->email)])))
                ->concat($course->enrollments()->with('user:id,email')->get()->pluck('user.email'))
                ->push($course->instructor?->email)
                ->filter()
                ->map(fn (string $email): string => mb_strtolower($email))
                ->filter(fn (string $email): bool => $this->isUniversityEmail($course, $email))
                ->countBy(fn (string $email): string => substr((string) strrchr($email, '@'), 1))
                ->sortDesc()
                ->keys()
                ->first();

        return function (string $rollNumber) use ($domain, $taken): ?string {
            $email = $domain === null ? null : mb_strtolower($rollNumber).'@'.$domain;

            return $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false || in_array($email, $taken, true) ? null : $email;
        };
    }

    /**
     * Marks a student as dropped from a date; optionally takes them out of the classroom too.
     */
    public function drop(CourseRosterEntry $entry, CarbonImmutable $on, ?string $reason, bool $removeFromClassroom): void
    {
        DB::transaction(function () use ($entry, $on, $reason, $removeFromClassroom): void {
            $entry->forceFill(['dropped_on' => $on->toDateString(), 'drop_reason' => $reason])->save();

            if ($removeFromClassroom && $entry->user_id !== null) {
                CourseEnrollment::query()
                    ->where('course_id', $entry->course_id)
                    ->where('user_id', $entry->user_id)
                    ->where('status', EnrollmentStatus::Approved)
                    ->update(['status' => EnrollmentStatus::Dropped]);
            }
        });
    }

    /**
     * Takes a drop back; a student who was taken out of the classroom is let back in.
     */
    public function restore(CourseRosterEntry $entry): void
    {
        DB::transaction(function () use ($entry): void {
            $entry->forceFill(['dropped_on' => null, 'drop_reason' => null])->save();

            if ($entry->user_id !== null) {
                CourseEnrollment::query()
                    ->where('course_id', $entry->course_id)
                    ->where('user_id', $entry->user_id)
                    ->where('status', EnrollmentStatus::Dropped)
                    ->update(['status' => EnrollmentStatus::Approved]);
            }
        });
    }

    /**
     * Finds the roll number, name and email columns from the heading row, or falls back to that order.
     *
     * @param  list<string|null>  $firstRow
     * @return array{0: array{roll: int|null, name: int|null, email: int|null}, 1: int}
     */
    private function columns(array $firstRow): array
    {
        $columns = ['roll' => null, 'name' => null, 'email' => null];

        foreach ($firstRow as $index => $heading) {
            $heading = mb_strtolower((string) $heading);

            if ($columns['roll'] === null && preg_match('/roll|reg(istration)?\b|reg\.?\s*no|student\s*id/', $heading)) {
                $columns['roll'] = $index;
            } elseif ($columns['email'] === null && str_contains($heading, 'mail')) {
                $columns['email'] = $index;
            } elseif ($columns['name'] === null && str_contains($heading, 'name')) {
                $columns['name'] = $index;
            }
        }

        if ($columns['roll'] !== null || $columns['name'] !== null || $columns['email'] !== null) {
            return [$columns, 1];
        }

        return [['roll' => 0, 'name' => 1, 'email' => count($firstRow) > 2 ? 2 : null], 0];
    }
}
