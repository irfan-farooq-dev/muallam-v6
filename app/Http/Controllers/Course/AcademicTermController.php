<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveAcademicTermEventRequest;
use App\Http\Requests\Course\SaveAcademicTermRequest;
use App\Models\Course\AcademicTerm;
use App\Models\Course\AcademicTermEvent;
use App\Models\Course\Course;
use App\Services\Course\ClassScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Teaching > Academic terms: university semesters an instructor enters from the university's calendar (classes
 * start and end, breaks, exam weeks, holidays, deadlines) and reuses for all their courses that semester. Shared
 * terms can be picked by other instructors. Changing a term updates the classes of every course that follows it.
 *
 * `?course={slug}` (from a course's Schedule tab) adds a link back to that course; `?edit={id}` opens a calendar
 * entry in the form.
 */
class AcademicTermController extends Controller
{
    public function __construct(private ClassScheduler $scheduler) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('courses.instructor.terms.index', [
            'myTerms' => AcademicTerm::query()->whereBelongsTo($user, 'owner')->withCount(['courses', 'events'])->latest('classes_start_on')->get(),
            'sharedTerms' => AcademicTerm::query()->where('is_shared', true)->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->getKey()))
                ->with('owner:id,name')->withCount('events')->latest('classes_start_on')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('courses.instructor.terms.form', ['term' => new AcademicTerm, 'editing' => null, 'backTo' => $this->backTo($request)]);
    }

    public function store(SaveAcademicTermRequest $request): RedirectResponse
    {
        $term = new AcademicTerm($request->validated());
        $term->owner()->associate($request->user());
        $term->save();

        return redirect()->route('instructor.terms.edit', [$term, 'course' => $request->query('course')])
            ->with('success', "“{$term->name}” added. Now add its breaks, exam weeks, holidays and deadlines.");
    }

    public function edit(Request $request, AcademicTerm $academicTerm): View
    {
        Gate::authorize('update', $academicTerm);

        $academicTerm->load(['events', 'owner:id,name'])->loadCount('courses');

        return view('courses.instructor.terms.form', [
            'term' => $academicTerm,
            'editing' => $academicTerm->events->firstWhere('id', $request->integer('edit')),
            'backTo' => $this->backTo($request),
        ]);
    }

    public function update(SaveAcademicTermRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $academicTerm->update($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return $this->toTerm($request, $academicTerm, 'Term saved. The classes of the courses that follow it were updated.');
    }

    public function destroy(AcademicTerm $academicTerm): RedirectResponse
    {
        Gate::authorize('delete', $academicTerm);

        $name = $academicTerm->name;
        $academicTerm->delete();

        return redirect()->route('instructor.terms.index')
            ->with('success', "“{$name}” deleted. Courses that followed it keep their classes.");
    }

    public function storeEvent(SaveAcademicTermEventRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $academicTerm->events()->create($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return $this->toTerm($request, $academicTerm, 'Added to the calendar.');
    }

    public function updateEvent(SaveAcademicTermEventRequest $request, AcademicTerm $academicTerm, AcademicTermEvent $event): RedirectResponse
    {
        $event->update($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return $this->toTerm($request, $academicTerm, 'Calendar entry saved.');
    }

    public function destroyEvent(Request $request, AcademicTerm $academicTerm, AcademicTermEvent $event): RedirectResponse
    {
        Gate::authorize('update', $academicTerm);

        $event->delete();
        $this->scheduler->syncTerm($academicTerm);

        return $this->toTerm($request, $academicTerm, 'Removed from the calendar.');
    }

    private function toTerm(Request $request, AcademicTerm $term, string $message): RedirectResponse
    {
        return redirect()->route('instructor.terms.edit', [$term, 'course' => $request->query('course')])->with('success', $message);
    }

    /**
     * The course whose Schedule tab sent the instructor here, if they may manage it.
     */
    private function backTo(Request $request): ?Course
    {
        $course = Course::query()->where('slug', (string) $request->query('course'))->first();

        return $course !== null && $request->user()->can('manage', $course) ? $course : null;
    }
}
