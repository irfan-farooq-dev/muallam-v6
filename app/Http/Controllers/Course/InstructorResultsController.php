<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\AssessmentKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveAssessmentRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseAssessment;
use App\Services\Course\CourseResults;
use App\Services\Course\StudentMarksSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function show(Request $request, Course $course, StudentMarksSheet $marksSheets): View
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
            'studentsSeeMarks' => $this->results->studentsSeeMarks($course),
            'itemCounts' => $this->results->itemCounts($course, $sheet['assessments']),
            'uncounted' => $sheet['assessments']->isEmpty() ? collect() : $this->results->uncountedActivities($course, $sheet['assessments']),
            'hasRoster' => $course->rosterEntries()->exists(),
            'percentages' => CourseResults::sessionalPercentages($sheet['assessments']),
            'suggested' => $this->results->suggestedWeights($course),
            'canEdit' => $canEdit = Gate::allows('update', $course),
            'marksEmails' => $canEdit && $sheet['assessments']->isNotEmpty() && $sheet['rows'] !== [] ? $marksSheets->emailOverview($course, $sheet['rows']) : null,
        ]);
    }

    public function universityScheme(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced() || $course->assessments()->exists(), 409);

        $this->results->useUniversityScheme($course);

        return redirect()->route('instructor.courses.results', $course)->with('success', 'Marks scheme added: Sessional 25, Midterm 35 (paper out of 50), Final 40 (paper out of 120). Edit an exam if its paper has another total.');
    }

    /**
     * The sessional total and each sessional part's percentage of it.
     */
    public function shareSessional(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $assessments = $course->assessments()->get();
        $parts = $assessments->filter->isSessional();
        abort_if($parts->isEmpty(), 409);
        $exams = (float) $assessments->reject->isSessional()->sum('weight');

        $rules = ['total' => ['required', 'numeric', 'gt:0', 'max:'.(100 - $exams)], 'percent' => ['required', 'array'], 'best' => ['array'], 'best.*' => ['nullable', 'integer', 'min:1', 'max:50']];

        foreach ($parts as $part) {
            $rules["percent.{$part->id}"] = ['required', 'numeric', 'min:0', 'max:100'];
        }

        $validated = $request->validateWithBag('sessional', $rules, [
            'total.max' => 'The sessional can be at most '.CourseAssessment::number(100 - $exams).'; the exams have the rest of the 100.',
            'best.*' => 'Count at least the best 1, or leave the box empty to count all.',
            'percent.*.required' => 'Enter a percentage for every part (0 is fine).',
        ]);
        $percentages = $parts->mapWithKeys(fn (CourseAssessment $part): array => [$part->id => (float) $validated['percent'][$part->id]])->all();

        if (abs(array_sum($percentages) - 100) > 0.05) {
            throw ValidationException::withMessages(['percent' => 'The percentages add up to '.CourseAssessment::number(array_sum($percentages)).'%; they must add up to 100%.'])->errorBag('sessional');
        }

        $this->results->shareSessional($course, (float) $validated['total'], $percentages, $validated['best'] ?? []);

        return redirect()->route('instructor.courses.results', $course)->with('success', 'Sessional shares saved.');
    }

    public function store(SaveAssessmentRequest $request, Course $course): RedirectResponse
    {
        abort_if($course->isSelfPaced(), 404);

        $assessment = $course->assessments()->make($request->attributesToSave());
        $assessment->kind = AssessmentKind::from($request->validated('kind'));

        if ($assessment->isSessional()) {
            $this->results->addSessionalPart($course, $assessment);

            return redirect()->route('instructor.courses.results', $course)->withFragment('sessional-shares')
                ->with('success', "“{$assessment->name}” added.".((float) $assessment->weight > 0 ? '' : ' Now set its percentage of the sessional.'));
        }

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

        $this->results->removePart($course, $assessment);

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
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:255'],
        ], ['marks.*.max' => 'Marks can be at most '.CourseAssessment::number((float) $assessment->out_of).'.', 'marks.*.numeric' => 'Enter a number.']);

        return $this->examRecorded($course, $assessment, $this->results->recordExam($assessment, $validated['marks'] ?? [], $validated['absent'] ?? [], [], $validated['notes'] ?? []));
    }

    /**
     * An exam kept per CLO: one box per CLO, added up here. A student with some boxes filled gets 0 for the others.
     */
    private function recordExamPerClo(Request $request, Course $course, CourseAssessment $assessment): RedirectResponse
    {
        $rules = ['clo' => ['array'], 'clo.*' => ['array'], 'absent' => ['array'], 'notes' => ['array'], 'notes.*' => ['nullable', 'string', 'max:255']];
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

        return $this->examRecorded($course, $assessment, $this->results->recordExam($assessment, $marks, $validated['absent'] ?? [], $breakdowns, $validated['notes'] ?? []));
    }

    private function examRecorded(Course $course, CourseAssessment $assessment, int $saved): RedirectResponse
    {
        return redirect()->route('instructor.courses.results', $course)
            ->with('success', "{$assessment->name} marks saved for ".trans_choice('{1} 1 student|[2,*] :count students', $saved).'.');
    }

    /**
     * Whether students see their marks (each part, sessional and total) in the classroom. Showing them also shows
     * the marks hidden since an import; hiding them hides every mark, also on the activities themselves.
     */
    public function visibility(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        if ($request->boolean('results_visible')) {
            $this->results->showToStudents($course);
        } else {
            $this->results->hideFromStudents($course);
        }

        return redirect()->route($request->input('from') === 'activities' ? 'instructor.courses.activities.index' : 'instructor.courses.results', $course)
            ->with('success', $course->results_visible ? 'Students can now see their marks.' : 'Marks are hidden from students. Click “Show to students” when they are ready.');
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
