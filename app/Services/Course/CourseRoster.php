<?php

namespace App\Services\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A university class's roster: importing the university's list (CSV), linking rows to the members who join, and
 * dropping students.
 */
class CourseRoster
{
    public const IMPORT_ROWS_MAX = 1000;

    /**
     * Links a joining student to their roster row (same email), unless the row is already someone else's.
     */
    public function linkEnrollment(CourseEnrollment $enrollment): void
    {
        $email = CourseRosterEntry::normalizeEmail($enrollment->user?->email);

        if ($email === null || in_array($enrollment->status, [EnrollmentStatus::Rejected, EnrollmentStatus::Cancelled], true)) {
            return;
        }

        CourseRosterEntry::query()
            ->where('course_id', $enrollment->course_id)
            ->where('email', $email)
            ->whereNull('user_id')
            ->limit(1)
            ->update(['user_id' => $enrollment->user_id]);
    }

    /**
     * Links every unlinked row to an enrolled member with the same email (after an import or an edit).
     */
    public function linkAll(Course $course): void
    {
        $enrolled = $course->enrollments()
            ->whereNotIn('status', [EnrollmentStatus::Rejected, EnrollmentStatus::Cancelled])
            ->with('user:id,email')
            ->get()
            ->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->user !== null)
            ->keyBy(fn (CourseEnrollment $enrollment): string => (string) CourseRosterEntry::normalizeEmail($enrollment->user->email));
        $linkedUserIds = $course->rosterEntries()->whereNotNull('user_id')->pluck('user_id')->all();

        foreach ($course->rosterEntries()->whereNull('user_id')->whereNotNull('email')->get() as $entry) {
            $enrollment = $enrolled->get($entry->email);

            if ($enrollment !== null && ! in_array($enrollment->user_id, $linkedUserIds, true)) {
                $entry->forceFill(['user_id' => $enrollment->user_id])->save();
                $linkedUserIds[] = $enrollment->user_id;
            }
        }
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
        $rows = $this->readCsv($file);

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
     * @return list<list<string|null>>
     */
    private function readCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'rb');

        if ($handle === false) {
            return [];
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);
        // Excel in some regions saves with semicolons.
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : (str_contains($firstLine, "\t") && ! str_contains($firstLine, ',') ? "\t" : ',');
        $rows = [];

        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                $rows[] = [];

                continue;
            }

            $rows[] = array_map(fn ($cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $row);
        }

        fclose($handle);

        return $rows;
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
