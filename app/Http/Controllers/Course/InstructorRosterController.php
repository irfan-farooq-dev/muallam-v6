<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveRosterEntryRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Services\Course\CourseRoster;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Instructor studio > Roster (instructor-led courses): the class list from the university (roll number, name,
 * email), who of them joined, who dropped, and who may join (university email domain, roster only).
 * `?edit={id}` opens a row in the form.
 */
class InstructorRosterController extends Controller
{
    public function __construct(private CourseRoster $roster) {}

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        // Members who joined before their row was there, or before roll numbers were read from emails.
        $this->roster->linkAll($course);

        $entries = $course->rosterEntries()->with('user:id,name,email')->get();
        // Members in the course who are not on the roster (e.g. joined with another email).
        $notOnRoster = $course->enrollments()
            ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
            ->whereNotIn('user_id', $entries->pluck('user_id')->filter()->all())
            ->with('user:id,name,email')
            ->get();
        $unmatchedEntries = $entries->filter(fn (CourseRosterEntry $entry): bool => $entry->user_id === null && ! $entry->isDropped())->values();

        return view('courses.instructor.roster', [
            'course' => $course,
            'entries' => $entries,
            'editing' => $entries->firstWhere('id', $request->integer('edit')),
            'notOnRoster' => $notOnRoster,
            'unmatchedEntries' => $unmatchedEntries,
            'suggestions' => $this->roster->suggestMatches($notOnRoster, $unmatchedEntries),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    /**
     * Who may join: only university emails (a domain), and/or only students on the roster.
     */
    public function updateSettings(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);

        $request->merge(['join_email_domain' => Str::lower(ltrim(trim((string) $request->input('join_email_domain')), '@')) ?: null]);
        $validated = $request->validateWithBag('settings', [
            'join_email_domain' => ['nullable', 'string', 'max:100', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/'],
            'roster_only' => ['boolean'],
        ], ['join_email_domain.regex' => 'Enter a domain such as pucit.edu.pk.']);

        $course->forceFill(['join_email_domain' => $validated['join_email_domain'], 'roster_only' => $request->boolean('roster_only')])->save();

        return redirect()->route('instructor.courses.roster', $course)->with('success', 'Joining settings saved.');
    }

    public function import(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);

        $request->validateWithBag('import', [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ], ['file.mimes' => 'Upload a CSV file (in Excel: File > Save As > CSV).']);

        $result = $this->roster->import($course, $request->file('file'));
        $summary = "Roster imported: {$result['added']} added, {$result['updated']} updated, {$result['unchanged']} unchanged.";

        return redirect()->route('instructor.courses.roster', $course)
            ->with($result['errors'] === [] ? 'success' : 'warning', $summary)
            ->with('importErrors', $result['errors']);
    }

    public function store(SaveRosterEntryRequest $request, Course $course): RedirectResponse
    {
        abort_if($course->isSelfPaced(), 404);

        $entry = $course->rosterEntries()->make($request->safe()->only(['roll_number', 'name', 'email']));
        $entry->user_id = $request->validated('user_id');
        $entry->save();
        $this->roster->linkAll($course);

        return redirect()->route('instructor.courses.roster', $course)->with('success', "{$entry->name} added to the roster.");
    }

    public function update(SaveRosterEntryRequest $request, Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        $rosterEntry->fill($request->safe()->only(['roll_number', 'name', 'email']));

        if ($rosterEntry->isDirty('email')) {
            $rosterEntry->user_id = null;
        }

        $rosterEntry->save();
        $this->roster->linkAll($course);

        return redirect()->route('instructor.courses.roster', $course)->with('success', 'Saved.');
    }

    /**
     * Matches a member who joined with a different email to their roster row.
     */
    public function match(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $request->validateWithBag('entry', [
            'user_id' => ['required', 'integer'],
            'roster_entry_id' => ['required', 'integer'],
        ], ['roster_entry_id.required' => 'Choose the roll number.']);
        $entry = $course->rosterEntries()->whereKey($validated['roster_entry_id'])->whereNull('user_id')->firstOrFail();
        $enrollment = $course->enrollments()
            ->where('user_id', $validated['user_id'])
            ->whereIn('status', [EnrollmentStatus::Approved, EnrollmentStatus::Pending])
            ->firstOrFail();
        abort_if($course->rosterEntries()->where('user_id', $enrollment->user_id)->exists(), 409, 'That member is already on the roster.');

        $entry->forceFill(['user_id' => $enrollment->user_id])->save();

        return redirect()->route('instructor.courses.roster', $course)->with('success', "{$enrollment->user->name} is matched to {$entry->roll_number}.");
    }

    /**
     * Adds a member to the class by their account email (e.g. a late student, or the instructor's own test account).
     */
    public function addMember(Request $request, Course $course, Notifier $notifier): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);
        abort_unless($course->isListed(), 409, 'Students can be added once the course is approved.');

        $request->merge([
            'member_email' => CourseRosterEntry::normalizeEmail($request->input('member_email')),
            'member_roll_number' => CourseRosterEntry::normalizeRollNumber((string) $request->input('member_roll_number')) ?: null,
        ]);
        $validated = $request->validateWithBag('member', [
            'member_email' => ['required', 'email', 'max:255'],
            'member_roll_number' => ['nullable', 'string', 'max:'.CourseRosterEntry::ROLL_NUMBER_MAX],
        ], ['member_email.required' => 'Enter the email of their Muallam account.']);
        $member = User::query()->where('email', $validated['member_email'])->first();

        if ($member === null || $course->isTaughtBy($member)) {
            throw ValidationException::withMessages(['member_email' => $member === null
                ? 'No Muallam account has this email. Ask them to sign up first.'
                : 'This account teaches the course. Use another account.'])->errorBag('member');
        }

        $wasEnrolled = $course->isEnrolledBy($member);
        $enrollment = $this->roster->addMember($course, $member, $validated['member_roll_number'], $request->user());

        if (! $wasEnrolled) {
            $notifier->enrollmentApproved($enrollment);
        }

        return redirect()->route('instructor.courses.roster', $course)->with('success', "{$member->name} is in the class.");
    }

    public function drop(Request $request, Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $request->validateWithBag('drop', [
            'dropped_on' => ['required', 'date_format:Y-m-d'],
            'drop_reason' => ['nullable', 'string', 'max:255'],
            'remove_from_classroom' => ['boolean'],
        ]);

        $this->roster->drop($rosterEntry, CarbonImmutable::parse($validated['dropped_on']), Str::squish((string) ($validated['drop_reason'] ?? '')) ?: null, $request->boolean('remove_from_classroom'));

        return redirect()->route('instructor.courses.roster', $course)->withFragment(self::rowAnchor($rosterEntry))
            ->with('success', "{$rosterEntry->name} is marked as dropped.");
    }

    public function restore(Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        Gate::authorize('update', $course);

        $this->roster->restore($rosterEntry);

        return redirect()->route('instructor.courses.roster', $course)->withFragment(self::rowAnchor($rosterEntry))
            ->with('success', "{$rosterEntry->name} is back in the class.");
    }

    public function destroy(Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        Gate::authorize('update', $course);

        $rosterEntry->delete();

        return redirect()->route('instructor.courses.roster', $course)->with('success', "{$rosterEntry->name} removed from the roster.");
    }

    /**
     * The student's row on the roster, so the page comes back where the instructor was.
     */
    public static function rowAnchor(CourseRosterEntry $entry): string
    {
        return 'roster-entry-'.$entry->id;
    }
}
