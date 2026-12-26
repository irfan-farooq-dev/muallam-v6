<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseRosterEntry;
use App\Services\Course\CourseResults;
use App\Services\Course\StudentMarksSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Instructor studio > Results > a student: their marks sheet, its PDF, and emailing it to them.
 */
class InstructorMarksSheetController extends Controller
{
    public function __construct(private StudentMarksSheet $sheets) {}

    public function show(Course $course, CourseRosterEntry $rosterEntry, CourseResults $results): View
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        return view('courses.instructor.marks-sheet', $this->sheets->for($course, $rosterEntry) + [
            'recipient' => $this->sheets->recipient($rosterEntry),
            'hiddenMarks' => $results->hiddenMarks($course),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function pdf(Course $course, CourseRosterEntry $rosterEntry): Response
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        return response($this->sheets->pdf($course, $rosterEntry), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->sheets->fileName($course, $rosterEntry).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function email(Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($course->assessments()->exists(), 409, 'Set the marks scheme first.');
        abort_if($rosterEntry->isDropped(), 409, 'This student is marked as dropped.');

        $page = redirect()->route('instructor.courses.results.student', [$course, $rosterEntry]);
        $email = $this->sheets->recipient($rosterEntry);

        if ($email === null) {
            return $page->with('error', "{$rosterEntry->name} has no email. Add it on the Roster tab.");
        }

        try {
            $this->sheets->email($course, $rosterEntry, $email);
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            return $page->with('error', 'The email could not be sent. Try again in a few minutes, or download the PDF and send it yourself.');
        }

        return $page->with('success', "Marks sheet sent to {$email}.");
    }

    /**
     * Every student's sheet, sent in the background a few at a time; `only=failed` tries just those again.
     */
    public function emailAll(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);
        abort_unless($course->assessments()->exists(), 409, 'Set the marks scheme first.');

        $count = $this->sheets->emailAll($course, $request->input('only') === 'failed');

        return redirect()->route('instructor.courses.results', $course)->with(...$count === 0
            ? ['error', 'Nobody to email: students need marks and an email address.']
            : ['success', 'Marks sheets are on their way to '.trans_choice('{1} 1 student|[2,*] :count students', $count).'. A few go out each minute.']);
    }

    public function stopEmails(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $count = $this->sheets->stopEmails($course);

        return redirect()->route('instructor.courses.results', $course)->with('success', $count === 0
            ? 'All marks sheets had already been sent.'
            : 'Stopped. '.trans_choice('{1} 1 student was|[2,*] :count students were', $count).' not emailed.');
    }
}
