<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Services\Course\UniversityMarksSheet;
use App\Support\CsvFile;
use App\Support\XlsxFile;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio > Results > University CMS sheet: the marks in the columns of the university CMS, to view or to
 * download. `layout[part id]` and `out_of[part id]` in the address choose how a sessional part is laid out;
 * `leave_out[]` names roll number groups to leave out.
 */
class InstructorCmsSheetController extends Controller
{
    public function __construct(private readonly UniversityMarksSheet $marks) {}

    public function show(Request $request, Course $course): View
    {
        return view('courses.instructor.results-cms', [
            'course' => $course,
            'sheet' => $sheet = $this->sheet($request, $course),
            'choices' => [
                'layout' => collect($sheet['parts'])->mapWithKeys(fn (array $layout): array => [$layout['part']->id => $layout['separate'] ? 'separate' : 'together'])->all(),
                'leave_out' => array_map(strval(...), array_keys(array_filter($sheet['groups'], fn (array $group): bool => ! $group['included']))),
                'out_of' => collect($sheet['parts'])->mapWithKeys(fn (array $layout): array => [$layout['part']->id => $layout['outOf']])->all(),
            ],
        ]);
    }

    public function download(Request $request, Course $course, string $format): Response
    {
        abort_if($format === 'xlsx' && ! XlsxFile::isSupported(), 404);

        $rows = UniversityMarksSheet::fileRows($this->sheet($request, $course));
        $name = Str::slug(implode(' ', array_filter([$course->code, $course->title, $course->class_section, 'cms marks']))).'.'.$format;

        // Like the CMS's own file, the CSV has no byte-order mark: the first heading must be exactly "Roll No.".
        return response($format === 'xlsx' ? XlsxFile::make($rows, 'Marks') : CsvFile::make($rows, withMark: false), 200, [
            'Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sheet(Request $request, Course $course): array
    {
        Gate::authorize('manage', $course);
        abort_if($course->isSelfPaced(), 404);

        return $this->marks->sheet($course, (array) $request->query('layout', []), (array) $request->query('out_of', []), (array) $request->query('leave_out', []));
    }
}
