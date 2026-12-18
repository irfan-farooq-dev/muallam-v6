<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAcademicTermEventRequest;
use App\Http\Requests\Admin\SaveAcademicTermRequest;
use App\Models\Course\AcademicTerm;
use App\Models\Course\AcademicTermEvent;
use App\Services\Course\ClassScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Academic terms: university semesters entered from the university's calendar (classes start and end,
 * breaks, exam weeks, holidays, deadlines). Instructors pick a term for their class, and its classes are
 * generated around these dates; changing a term updates the classes of every course that follows it.
 */
class AcademicTermController extends Controller
{
    public function __construct(private ClassScheduler $scheduler) {}

    public function index(): View
    {
        return view('admin.academic-terms.index', [
            'terms' => AcademicTerm::query()->withCount(['courses', 'events'])->latest('classes_start_on')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.academic-terms.form', ['term' => new AcademicTerm, 'editing' => null]);
    }

    public function store(SaveAcademicTermRequest $request): RedirectResponse
    {
        $term = AcademicTerm::create($request->validated());

        return redirect()->route('admin.academic-terms.edit', $term)
            ->with('success', "“{$term->name}” added. Now add its breaks, exam weeks, holidays and deadlines.");
    }

    public function edit(Request $request, AcademicTerm $academicTerm): View
    {
        $academicTerm->load('events')->loadCount('courses');

        return view('admin.academic-terms.form', [
            'term' => $academicTerm,
            'editing' => $academicTerm->events->firstWhere('id', (int) $request->query('edit')),
        ]);
    }

    public function update(SaveAcademicTermRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $academicTerm->update($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return redirect()->route('admin.academic-terms.edit', $academicTerm)->with('success', 'Term saved. Classes of the courses that follow it were updated.');
    }

    public function destroy(AcademicTerm $academicTerm): RedirectResponse
    {
        $name = $academicTerm->name;
        $academicTerm->delete();

        return redirect()->route('admin.academic-terms.index')
            ->with('success', "“{$name}” deleted. Courses that followed it keep their classes.");
    }

    public function storeEvent(SaveAcademicTermEventRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        $academicTerm->events()->create($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return redirect()->route('admin.academic-terms.edit', $academicTerm)->with('success', 'Added to the calendar.');
    }

    public function updateEvent(SaveAcademicTermEventRequest $request, AcademicTerm $academicTerm, AcademicTermEvent $event): RedirectResponse
    {
        $event->update($request->validated());
        $this->scheduler->syncTerm($academicTerm);

        return redirect()->route('admin.academic-terms.edit', $academicTerm)->with('success', 'Calendar entry saved.');
    }

    public function destroyEvent(AcademicTerm $academicTerm, AcademicTermEvent $event): RedirectResponse
    {
        $event->delete();
        $this->scheduler->syncTerm($academicTerm);

        return redirect()->route('admin.academic-terms.edit', $academicTerm)->with('success', 'Removed from the calendar.');
    }
}
