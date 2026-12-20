<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\ClassSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveClassSessionRequest;
use App\Http\Requests\Course\SaveTimetableRequest;
use App\Models\Course\AcademicTerm;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Services\Course\ClassScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio > Schedule (instructor-led courses): the academic term and weekly timetable, and the classes
 * made from them. The instructor can call off a class, move it, link its lesson, or add a make-up class.
 * `?edit={id}` opens a class in the form.
 */
class InstructorScheduleController extends Controller
{
    public function __construct(private ClassScheduler $scheduler) {}

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        $course->load(['academicTerm.events', 'timetableSlots', 'sections.lectures:id,course_section_id,title']);

        return view('courses.instructor.schedule', [
            'course' => $course,
            // The instructor's own and shared terms (admins: all), plus the one the course already follows.
            'terms' => AcademicTerm::query()
                ->with('owner:id,name')
                ->where(fn ($query) => $query->availableTo($request->user())->orWhere('id', $course->academic_term_id))
                ->latest('classes_start_on')
                ->get(),
            'plan' => $this->scheduler->plan($course),
            'editing' => $course->classSessions()->find($request->integer('edit')),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function updateTimetable(SaveTimetableRequest $request, Course $course): RedirectResponse
    {
        abort_if($course->isSelfPaced(), 404);

        // The slots before the change, so a new room or end time reaches the classes made from them.
        $previousSlots = $this->scheduler->slotDetails($course->timetableSlots()->get());

        DB::transaction(function () use ($request, $course): void {
            $course->forceFill(['academic_term_id' => $request->validated('academic_term_id')])->save();
            $course->timetableSlots()->delete();
            $course->timetableSlots()->createMany($request->validated('slots'));
        });

        $counts = $this->scheduler->sync($course, $previousSlots);

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'Timetable saved. '.$this->describe($counts));
    }

    public function storeSession(SaveClassSessionRequest $request, Course $course): RedirectResponse
    {
        abort_if($course->isSelfPaced(), 404);

        $course->classSessions()->create($request->validated());

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'Make-up class added.');
    }

    public function updateSession(SaveClassSessionRequest $request, Course $course, CourseClassSession $classSession): RedirectResponse
    {
        $classSession->update($request->validated());

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'Class saved.');
    }

    /**
     * Calls a class off (e.g. the instructor is away); a reason is optional and shown to students.
     */
    public function cancelSession(Request $request, Course $course, CourseClassSession $classSession): RedirectResponse
    {
        Gate::authorize('update', $course);
        $note = Str::squish((string) $request->validate(['note' => ['nullable', 'string', 'max:'.CourseClassSession::NOTE_MAX]])['note'] ?? '');

        $classSession->forceFill(['status' => ClassSessionStatus::Cancelled, 'cancelled_by_term' => false, 'note' => $note ?: null])->save();

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'Class called off.');
    }

    public function restoreSession(Course $course, CourseClassSession $classSession): RedirectResponse
    {
        Gate::authorize('update', $course);

        $classSession->forceFill(['status' => ClassSessionStatus::Scheduled, 'cancelled_by_term' => false, 'note' => null])->save();

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'The class is back on.');
    }

    /**
     * Only make-up classes can be deleted; timetable classes are called off instead, so the plan stays complete.
     */
    public function destroySession(Course $course, CourseClassSession $classSession): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($classSession->isMakeup(), 409, 'Call a timetable class off instead of deleting it.');

        $classSession->delete();

        return redirect()->route('instructor.courses.schedule', $course)->with('success', 'Make-up class deleted.');
    }

    /**
     * @param  array{created: int, cancelled: int, restored: int, removed: int}  $counts
     */
    private function describe(array $counts): string
    {
        $parts = array_filter([
            $counts['created'] ? trans_choice('{1} 1 class added|[2,*] :count classes added', $counts['created']) : null,
            $counts['cancelled'] ? trans_choice('{1} 1 class called off for the calendar|[2,*] :count classes called off for the calendar', $counts['cancelled']) : null,
            $counts['restored'] ? trans_choice('{1} 1 class back on|[2,*] :count classes back on', $counts['restored']) : null,
            $counts['removed'] ? trans_choice('{1} 1 class removed|[2,*] :count classes removed', $counts['removed']) : null,
        ]);

        return $parts === [] ? 'No classes changed.' : ucfirst(implode(', ', $parts)).'.';
    }
}
