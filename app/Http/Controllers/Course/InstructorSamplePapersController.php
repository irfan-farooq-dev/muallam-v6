<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\SamplePosition;
use App\Http\Controllers\Controller;
use App\Models\Course\ActivitySamplePaper;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Services\Course\ActivityMarks;
use App\Services\Course\CourseFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * University classes: sample papers of an activity for the course file. Suggests the students with the highest
 * marks, nearest the average and the lowest; the instructor uploads photos (or a PDF) of each paper.
 */
class InstructorSamplePapersController extends Controller
{
    public const FILES_MAX = 10;

    public const FILE_MAX_KILOBYTES = 5120;

    public function __construct(private ActivityMarks $marks, private CourseFiles $files) {}

    public function show(Course $course, CourseActivity $activity): View
    {
        Gate::authorize('update', $course);

        $entries = $course->rosterEntries()->get();

        return view('courses.instructor.activities.samples', [
            'course' => $course,
            'activity' => $activity,
            'entries' => $entries,
            ...$this->marks->samplePicks($activity, $entries),
            'papers' => $activity->samplePapers()->with('rosterEntry')->get()->groupBy(fn (ActivitySamplePaper $paper): string => $paper->position->value),
        ]);
    }

    public function store(Request $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $request->validateWithBag('samples', [
            'position' => ['required', Rule::enum(SamplePosition::class)],
            'course_roster_entry_id' => ['required', Rule::exists('course_roster_entries', 'id')->where('course_id', $course->id)],
            'files' => ['required', 'array', 'max:'.self::FILES_MAX],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.self::FILE_MAX_KILOBYTES],
        ], [
            'files.required' => 'Choose the photos of the paper.',
            'files.max' => 'Upload at most '.self::FILES_MAX.' files at a time.',
            'files.*.mimes' => 'Upload photos (JPG, PNG, WebP) or a PDF.',
            'files.*.max' => 'Each file can be at most 5 MB.',
        ]);

        $position = SamplePosition::from($validated['position']);
        // A different student for this position replaces the earlier paper.
        $replaced = $activity->samplePapers()->where('position', $position)->where('course_roster_entry_id', '!=', $validated['course_roster_entry_id'])->get();
        $this->files->delete($replaced->pluck('file_path'));
        $activity->samplePapers()->whereKey($replaced->modelKeys())->delete();

        foreach ($request->file('files') as $file) {
            $activity->samplePapers()->create([
                'course_roster_entry_id' => $validated['course_roster_entry_id'],
                'position' => $position,
                ...$this->files->storeSamplePaper($course, $file),
            ]);
        }

        return redirect()->route('instructor.courses.activities.samples', [$course, $activity])
            ->with('success', $position->label().' sample paper saved ('.trans_choice('{1} 1 file|[2,*] :count files', count($request->file('files'))).').');
    }

    public function file(Course $course, CourseActivity $activity, ActivitySamplePaper $samplePaper): StreamedResponse
    {
        Gate::authorize('manage', $course);

        return Storage::disk(CourseFiles::DISK)->response($samplePaper->file_path, $samplePaper->original_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Course $course, CourseActivity $activity, ActivitySamplePaper $samplePaper): RedirectResponse
    {
        Gate::authorize('update', $course);

        $samplePaper->delete();
        $this->files->delete([$samplePaper->file_path]);

        return redirect()->route('instructor.courses.activities.samples', [$course, $activity])->with('success', 'File removed.');
    }
}
