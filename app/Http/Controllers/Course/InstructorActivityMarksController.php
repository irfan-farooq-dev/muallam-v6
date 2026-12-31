<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\ClassSessionStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Services\Course\ActivityMarks;
use App\Services\Course\MarksExport;
use App\Services\Course\MarksImport;
use App\Support\CsvFile;
use App\Support\XlsxFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * University classes: entering an activity's marks for the whole roster on one screen, and importing many
 * activities' and exams' marks from the instructor's sheet (CSV or Excel, by roll number), with a preview first, and downloading them in the same layout. Works for students who never signed up too.
 */
class InstructorActivityMarksController extends Controller
{
    public function __construct(private ActivityMarks $marks, private MarksImport $import) {}

    public function edit(Course $course, CourseActivity $activity): View
    {
        Gate::authorize('update', $course);

        $entries = $course->rosterEntries()->get();

        return view('courses.instructor.activities.marks', [
            'course' => $course,
            'activity' => $activity,
            'entries' => $entries,
            'submissions' => $this->marks->forEntries($activity, $entries),
        ]);
    }

    public function update(Request $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $course);

        $total = (float) $activity->total_marks;
        $validated = $request->validate([
            'marks' => ['array'],
            'marks.*' => ['nullable', 'numeric', 'min:0', 'max:'.$total],
            'absent' => ['array'],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:255'],
        ], [
            'marks.*.max' => 'Marks can be at most '.CourseAssessment::number($total).'.',
            'marks.*.numeric' => 'Enter a number.',
        ]);

        $saved = $this->marks->recordGrid($activity, $validated['marks'] ?? [], $request->user(), $validated['absent'] ?? [], $validated['notes'] ?? []);

        return redirect()->route('instructor.courses.activities.marks', [$course, $activity])
            ->with('success', "Marks saved for “{$activity->title}”: ".trans_choice('{0} no students|{1} 1 student|[2,*] :count students', $saved).'.');
    }

    /**
     * Every activity's and exam's marks in the layout the import reads.
     */
    public function export(Course $course, string $format, MarksExport $export): Response
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);
        abort_if($format === 'xlsx' && ! XlsxFile::isSupported(), 404);

        $rows = $export->rows($course);
        $name = Str::slug(implode(' ', array_filter([$course->code, $course->title, $course->class_section, 'marks sheet']))).'.'.$format;

        return response($format === 'xlsx' ? XlsxFile::make($rows, 'Marks') : CsvFile::make($rows), 200, [
            'Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Reads a marks sheet (CSV or .xlsx) and shows what it would save.
     */
    public function readImport(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        abort_if($course->isSelfPaced(), 404);

        $request->validateWithBag('marksImport', [
            'file' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
            'create_missing' => ['boolean'],
            'empty_is_absent' => ['boolean'],
        ], ['file.extensions' => 'Upload an Excel (.xlsx) or CSV file. In Excel: File > Save As.', 'file.max' => 'The file can be at most 5 MB.']);

        $sheet = $this->import->read($course, $request->file('file')->getRealPath(), $request->boolean('create_missing'), $request->boolean('empty_is_absent'));

        if ($sheet['errors'] !== []) {
            return redirect()->route('instructor.courses.activities.index', $course)
                ->withErrors(['file' => $sheet['errors'][0]], 'marksImport')
                ->with('importErrors', $sheet['skipped']);
        }

        $request->session()->put(self::importKey($course), $sheet);

        return redirect()->route('instructor.courses.activities.import-marks', $course);
    }

    public function showImport(Request $request, Course $course): View|RedirectResponse
    {
        Gate::authorize('update', $course);
        $sheet = $request->session()->get(self::importKey($course));

        if ($sheet === null) {
            return redirect()->route('instructor.courses.activities.index', $course);
        }

        return view('courses.instructor.activities.import', [
            'course' => $course,
            'sheet' => $sheet,
            'classes' => $course->classSessions()->where('status', ClassSessionStatus::Scheduled)->whereDate('held_on', '<=', today()->toDateString())->get()->reverse()->values(),
        ]);
    }

    public function saveImport(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $validated = $request->validate(['add_students' => ['array'], 'add_students.*' => ['string'], 'classes' => ['array'], 'classes.*' => ['nullable', 'integer']]);
        $sheet = $request->session()->pull(self::importKey($course));
        abort_if($sheet === null, 410, 'The import expired; upload the file again.');

        $result = $this->import->save($course, $sheet, $request->user(), $validated['add_students'] ?? [], $validated['classes'] ?? []);

        return redirect()->route('instructor.courses.activities.index', $course)->with('importedActivities', ['new' => $result['new_ids'], 'changed' => $result['changed_ids']])->with('success',
            trans_choice('{0} No marks changed|{1} 1 mark saved|[2,*] :count marks saved', $result['marks'])
            .($result['created'] !== [] ? '. New activities: '.implode(', ', $result['created']) : '').'.'
            .($result['added'] > 0 ? ' '.trans_choice('{1} 1 student was|[2,*] :count students were', $result['added']).' added to the roster; click a name on the Attendance tab to mark all their classes.' : ''));
    }

    private static function importKey(Course $course): string
    {
        return 'marks_import.'.$course->getKey();
    }
}
