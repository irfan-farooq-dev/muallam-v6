<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\AttendanceMark;
use App\Enums\Course\ClassSessionStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseRosterEntry;
use App\Services\Course\AttendanceImport;
use App\Services\Course\CourseAttendance;
use App\Services\Course\CourseRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instructor studio > Attendance (instructor-led courses): the attendance sheet of the roster, taking a class's
 * attendance (P, A, L; NA for dropped students), and the CSV in the university's layout.
 */
class InstructorAttendanceController extends Controller
{
    public function __construct(private CourseAttendance $attendance, private AttendanceImport $import, private CourseRoster $roster) {}

    public function show(Course $course): View
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        $this->roster->linkAll($course);

        return view('courses.instructor.attendance', [
            'course' => $course,
            'sheet' => $this->attendance->sheet($course),
            // Classes up to today that can still be taken (or retaken), latest first.
            'classes' => $course->classSessions()
                ->where('status', ClassSessionStatus::Scheduled)
                ->whereDate('held_on', '<=', today()->toDateString())
                ->withCount('attendances')
                ->get()
                ->reverse()
                ->values(),
            // Students who joined but aren't matched to a roster row: they can't see their attendance.
            'unmatchedCount' => $course->enrollments()
                ->where('status', EnrollmentStatus::Approved)
                ->whereNotIn('user_id', $course->rosterEntries()->whereNotNull('user_id')->select('user_id'))
                ->count(),
            'hasRoster' => $course->rosterEntries()->exists(),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function take(Course $course, CourseClassSession $classSession): View
    {
        Gate::authorize('update', $course);
        abort_unless($classSession->canTakeAttendance(), 404);

        return view('courses.instructor.attendance-take', [
            'course' => $course,
            'classSession' => $classSession->load('lecture:id,title'),
            'entries' => $course->rosterEntries()->get(),
            'marks' => $classSession->attendances()->pluck('status', 'course_roster_entry_id')->all(),
        ]);
    }

    public function record(Request $request, Course $course, CourseClassSession $classSession): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($classSession->canTakeAttendance(), 404);

        $validated = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*' => [Rule::enum(AttendanceMark::class)],
        ], ['marks.required' => 'Mark at least one student.']);

        $saved = $this->attendance->record($classSession, $validated['marks']);

        return redirect()->route('instructor.courses.attendance', $course)
            ->with('success', "Attendance saved for {$classSession->held_on->format('l j M')}: ".trans_choice('{1} 1 student|[2,*] :count students', $saved).'.');
    }

    /**
     * The class did not take place after all: its marks go and it no longer counts as conducted.
     */
    public function clear(Course $course, CourseClassSession $classSession): RedirectResponse
    {
        Gate::authorize('update', $course);

        $classSession->attendances()->delete();

        return redirect()->route('instructor.courses.attendance', $course)->with('success', "Attendance for {$classSession->held_on->format('l j M')} cleared.");
    }

    /**
     * One student's attendance over all the classes taken so far, e.g. for a student added late.
     */
    public function student(Course $course, CourseRosterEntry $rosterEntry): View
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);

        return view('courses.instructor.attendance-student', [
            'course' => $course,
            'entry' => $rosterEntry,
            'attendance' => $this->attendance->forEntry($course, $rosterEntry, withDrafts: true),
            // Held already, but not taken for the class: they are taken from the Attendance page.
            'notTaken' => $course->classSessions()
                ->where('status', ClassSessionStatus::Scheduled)
                ->whereDate('held_on', '<=', today()->toDateString())
                ->whereDoesntHave('attendances')
                ->get(),
        ]);
    }

    public function recordStudent(Request $request, Course $course, CourseRosterEntry $rosterEntry): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($rosterEntry->isDropped(), 409, 'Dropped students need no attendance.');

        $validated = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*' => ['nullable', Rule::enum(AttendanceMark::class)],
        ]);

        $saved = $this->attendance->recordForEntry($course, $rosterEntry, $validated['marks']);

        return redirect()->route('instructor.courses.attendance', $course)
            ->with('success', "Attendance of {$rosterEntry->name} saved: ".trans_choice('{0} no classes marked|{1} 1 class marked|[2,*] :count classes marked', $saved).'.');
    }

    /**
     * Reads an attendance sheet (CSV) and shows what it would save.
     */
    public function readImport(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);

        $request->validateWithBag('attendanceImport', [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], ['file.mimes' => 'Upload a CSV file (in Excel: File > Save As > CSV).']);

        $sheet = $this->import->read($course, $request->file('file')->getRealPath());

        if ($sheet['errors'] !== []) {
            return redirect()->route('instructor.courses.attendance', $course)->withErrors(['file' => $sheet['errors'][0]], 'attendanceImport');
        }

        $request->session()->put(self::importKey($course), $sheet);

        return redirect()->route('instructor.courses.attendance.import', $course);
    }

    public function showImport(Request $request, Course $course): View|RedirectResponse
    {
        Gate::authorize('update', $course);
        $sheet = $request->session()->get(self::importKey($course));

        if ($sheet === null) {
            return redirect()->route('instructor.courses.attendance', $course);
        }

        return view('courses.instructor.attendance-import', ['course' => $course, 'sheet' => $sheet]);
    }

    public function saveImport(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $sheet = $request->session()->pull(self::importKey($course));
        abort_if($sheet === null, 410, 'The import expired; upload the file again.');

        $counts = $this->import->save($course, $sheet);

        return redirect()->route('instructor.courses.attendance', $course)->with('success', "Attendance imported for {$counts['classes']} "
            .str('class')->plural($counts['classes']).' ('.$counts['marks'].' marks)'
            .($counts['created'] > 0 ? '; '.$counts['created'].' '.str('class')->plural($counts['created']).' added that were not on the schedule' : '')
            .($counts['dropped'] > 0 ? '; '.$counts['dropped'].' '.str('student')->plural($counts['dropped']).' marked as dropped' : '').'.');
    }

    private static function importKey(Course $course): string
    {
        return 'attendance_import.'.$course->getKey();
    }

    public function export(Course $course): StreamedResponse
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        $rows = $this->attendance->csvRows($course);
        $name = Str::slug(($course->code ? $course->code.' ' : '').$course->title.' '.($course->class_section ?? '')).'-attendance.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
