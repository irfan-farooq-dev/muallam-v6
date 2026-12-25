<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\AssessmentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveAssessmentRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Services\Course\CourseResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Instructor studio > Results (instructor-led courses): the marks scheme (sessional activity categories and
 * exams, with weights), entering exam marks, the result sheet and its CSV, and showing students their result.
 * `?edit={id}` opens a part in the form.
 */
class InstructorResultsController extends Controller
{
    public function __construct(private CourseResults $results) {}

    public function show(Request $request, Course $course): View
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        $sheet = $this->results->sheet($course);

        return view('courses.instructor.results', [
            'course' => $course,
            'sheet' => $sheet,
            'editing' => $sheet['assessments']->firstWhere('id', $request->integer('edit')),
            'activityTypes' => $course->activities()->pluck('activity_type')->map(fn (string $type): string => trim($type))->unique(fn (string $type): string => mb_strtolower($type))->values(),
            'hiddenMarks' => $this->results->hiddenMarks($course),
            'hasRoster' => $course->rosterEntries()->exists(),
            'suggested' => $this->results->suggestedWeights($course),
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    public function universityScheme(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced() || $course->assessments()->exists(), 409);

        $this->results->useUniversityScheme($course);

        return redirect()->route('instructor.courses.results', $course)->with('success', 'Marks scheme added: Sessional 25, Midterm 35, Final 40. Set what each exam is out of.');
    }

    /**
     * Shares the sessional weight among its categories equally or by how many items each has.
     */
    public function suggestWeights(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $mode = $request->validate(['mode' => ['required', 'in:equal,by_count']])['mode'];

        abort_unless($this->results->applySuggestedWeights($course, $mode), 409);

        return redirect()->route('instructor.courses.results', $course)->with('success', $mode === 'equal'
            ? 'Sessional weights shared equally.'
            : 'Sessional weights shared by how many items each part has.');
    }

    public function store(SaveAssessmentRequest $request, Course $course): RedirectResponse
    {
        abort_if($course->isSelfPaced(), 404);

        $assessment = $course->assessments()->make($request->attributesToSave());
        $assessment->kind = AssessmentKind::from($request->validated('kind'));
        $assessment->sort_order = (int) $course->assessments()->max('sort_order') + 1;
        $assessment->save();

        return redirect()->route('instructor.courses.results', $course)->with('success', "“{$assessment->name}” added.");
    }

    public function update(SaveAssessmentRequest $request, Course $course, CourseAssessment $assessment): RedirectResponse
    {
        $assessment->update($request->attributesToSave());

        return redirect()->route('instructor.courses.results', $course)->with('success', "“{$assessment->name}” saved.");
    }

    public function destroy(Course $course, CourseAssessment $assessment): RedirectResponse
    {
        Gate::authorize('update', $course);

        $assessment->delete();

        return redirect()->route('instructor.courses.results', $course)->with('success', "“{$assessment->name}” removed from the scheme.");
    }

    public function exam(Course $course, CourseAssessment $assessment): View
    {
        Gate::authorize('update', $course);
        abort_unless($assessment->isExam(), 404);

        return view('courses.instructor.results-exam', [
            'course' => $course,
            'exam' => $assessment,
            'entries' => $course->rosterEntries()->get(),
            'marks' => $assessment->examMarks()->get()->keyBy('course_roster_entry_id'),
        ]);
    }

    public function recordExam(Request $request, Course $course, CourseAssessment $assessment): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_unless($assessment->isExam(), 404);

        if ($assessment->breakdown) {
            return $this->recordExamPerClo($request, $course, $assessment);
        }

        $validated = $request->validate([
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:'.(float) $assessment->out_of],
            'absent' => ['array'],
        ], ['marks.*.max' => 'Marks can be at most '.CourseAssessment::number((float) $assessment->out_of).'.', 'marks.*.numeric' => 'Enter a number.']);

        return $this->examRecorded($course, $assessment, $this->results->recordExam($assessment, $validated['marks'] ?? [], $validated['absent'] ?? []));
    }

    /**
     * An exam kept per CLO: one box per CLO, added up here. A student with some boxes filled gets 0 for the others.
     */
    private function recordExamPerClo(Request $request, Course $course, CourseAssessment $assessment): RedirectResponse
    {
        $rules = ['clo' => ['array'], 'clo.*' => ['array'], 'absent' => ['array']];
        $messages = ['clo.*.*.numeric' => 'Enter a number.'];

        foreach ($assessment->breakdown as $index => $clo) {
            $rules["clo.*.{$index}"] = ['nullable', 'numeric', 'min:0', 'max:'.(float) $clo['out_of']];
            $messages["clo.*.{$index}.max"] = "{$clo['name']} can be at most ".CourseAssessment::number((float) $clo['out_of']).'.';
        }

        $validated = $request->validate($rules, $messages);
        $marks = [];
        $breakdowns = [];

        foreach ($validated['clo'] ?? [] as $entryId => $boxes) {
            if (collect($boxes)->every(fn (mixed $box): bool => $box === null || $box === '')) {
                continue;
            }

            foreach ($assessment->breakdown as $index => $clo) {
                $breakdowns[$entryId][$clo['name']] = round((float) ($boxes[$index] ?? 0), 2);
            }

            $marks[$entryId] = array_sum($breakdowns[$entryId]);
        }

        return $this->examRecorded($course, $assessment, $this->results->recordExam($assessment, $marks, $validated['absent'] ?? [], $breakdowns));
    }

    private function examRecorded(Course $course, CourseAssessment $assessment, int $saved): RedirectResponse
    {
        return redirect()->route('instructor.courses.results', $course)
            ->with('success', "{$assessment->name} marks saved for ".trans_choice('{1} 1 student|[2,*] :count students', $saved).'.');
    }

    /**
     * Whether students see their marks (each part, sessional and total) in the classroom. Showing them also shows
     * the marks hidden since an import.
     */
    public function visibility(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        if ($request->boolean('results_visible')) {
            $this->results->showToStudents($course);
        } else {
            $course->forceFill(['results_visible' => false])->save();
        }

        return redirect()->route($request->input('from') === 'activities' ? 'instructor.courses.activities.index' : 'instructor.courses.results', $course)
            ->with('success', $course->results_visible ? 'Students can now see their marks.' : 'Marks are hidden from students.');
    }

    public function export(Course $course): StreamedResponse
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        $rows = $this->results->csvRows($course);
        $name = Str::slug(($course->code ? $course->code.' ' : '').$course->title.' '.($course->class_section ?? '')).'-result.csv';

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
