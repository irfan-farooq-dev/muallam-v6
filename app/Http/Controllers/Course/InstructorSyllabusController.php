<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\MaterialKind;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveLectureRequest;
use App\Http\Requests\Course\SaveMaterialRequest;
use App\Http\Requests\Course\SaveSectionRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureMaterial;
use App\Services\Course\CourseFiles;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Instructor studio > Syllabus: sections, their lectures, and each lecture's materials (private files or links).
 * Every change reloads the page and returns to the section or lecture that changed.
 */
class InstructorSyllabusController extends Controller
{
    public const BULK_FILES_MAX = 20;

    public function __construct(private CourseFiles $files) {}

    public function show(Course $course): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.syllabus', [
            'course' => $course->load(['sections.lectures.materials', 'sections.lectures.post:id,title,slug,status']),
            'canEdit' => Gate::allows('update', $course),
            // The instructor's own posts that students could open (drafts can't be linked).
            'posts' => $course->instructor->posts()
                ->where('status', '!=', PostStatus::Draft)
                ->latest('updated_at')
                ->get(['id', 'title', 'status']),
        ]);
    }

    public function storeSection(SaveSectionRequest $request, Course $course): RedirectResponse
    {
        $section = $course->sections()->create([
            ...$request->validated(),
            'sort_order' => (int) $course->sections()->max('sort_order') + 1,
        ]);

        return $this->backTo($course, "section-{$section->id}", "Section “{$section->title}” added.");
    }

    public function updateSection(SaveSectionRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        $section->update($request->validated());

        return $this->backTo($course, "section-{$section->id}", 'Section saved.');
    }

    public function destroySection(Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('update', $course);

        $paths = LectureMaterial::whereIn('course_lecture_id', $section->lectures()->select('id'))->pluck('file_path');
        $section->delete();
        $this->files->delete($paths);

        return $this->backTo($course, 'syllabus', "Section “{$section->title}” and its lectures deleted.");
    }

    public function moveSection(Request $request, Course $course, CourseSection $section): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->move($request, $course->sections()->get(), $section);

        return $this->backTo($course, "section-{$section->id}");
    }

    public function storeLecture(SaveLectureRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        $lecture = $section->lectures()->create([
            ...$request->lectureAttributes(),
            'sort_order' => (int) $section->lectures()->max('sort_order') + 1,
        ]);

        return $this->backTo($course, "lecture-{$lecture->id}", "Lecture “{$lecture->title}” added.");
    }

    /**
     * A lecture added without choosing a section (a course with one or no sections): it goes in the first
     * section, made as "Lectures" when there is none.
     */
    public function storeCourseLecture(SaveLectureRequest $request, Course $course): RedirectResponse
    {
        return $this->storeLecture($request, $course, $this->defaultSection($course));
    }

    /**
     * Several files at once, one lecture each, titled from the file name ("03-Normalization.pdf" becomes
     * "03 Normalization") and in file-name order, each file attached to its lecture.
     */
    public function storeLecturesFromFiles(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);
        $megabytes = (int) round(config('muallam.course_material_max_kilobytes') / 1024);

        $validated = $request->validateWithBag('bulk', [
            'course_section_id' => ['nullable', 'integer', Rule::exists('course_sections', 'id')->where('course_id', $course->id)],
            'files' => ['required', 'array', 'max:'.self::BULK_FILES_MAX],
            'files.*' => ['file', 'mimes:'.implode(',', config('muallam.course_material_types')), 'max:'.config('muallam.course_material_max_kilobytes')],
        ], [
            'files.required' => 'Choose the files, one per lecture.',
            'files.max' => 'Add at most '.self::BULK_FILES_MAX.' files at a time.',
            'files.*.mimes' => 'Upload PDF, Word, PowerPoint, Excel, CSV, text, ZIP or image files.',
            'files.*.max' => "Each file must be {$megabytes} MB or smaller.",
            'files.*.uploaded' => 'A file could not be uploaded. It may be bigger than the server allows.',
        ]);

        $section = isset($validated['course_section_id']) ? $course->sections()->findOrFail($validated['course_section_id']) : $this->defaultSection($course);
        $files = collect($request->file('files'))->sortBy(fn ($file): string => $file->getClientOriginalName(), SORT_NATURAL | SORT_FLAG_CASE)->values();
        $order = (int) $section->lectures()->max('sort_order');
        $stored = [];

        try {
            DB::transaction(function () use ($course, $section, $files, &$order, &$stored): void {
                foreach ($files as $file) {
                    $material = $this->files->storeMaterial($course, $file);
                    $stored[] = $material['file_path'];
                    $title = self::titleFromFileName($file->getClientOriginalName());
                    $lecture = $section->lectures()->create(['title' => $title, 'sort_order' => ++$order]);
                    $lecture->materials()->create([
                        'kind' => MaterialKind::File->value,
                        'title' => $title,
                        ...$material,
                        'sort_order' => 1,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            $this->files->delete($stored);

            throw $exception;
        }

        return $this->backTo($course, "section-{$section->id}", trans_choice('{1} 1 lecture|[2,*] :count lectures', $files->count())." added to “{$section->title}”, one per file.");
    }

    /**
     * "03-Normalization_and keys.pdf" -> "03 Normalization and keys".
     */
    public static function titleFromFileName(string $name): string
    {
        $title = Str::squish(str_replace(['_', '-', '.'], ' ', pathinfo($name, PATHINFO_FILENAME)));

        return Str::limit($title !== '' ? $title : 'Lecture', 250, '');
    }

    /**
     * The section lectures go in when none is chosen: the first one, or a new "Lectures" section.
     */
    private function defaultSection(Course $course): CourseSection
    {
        return $course->sections()->first() ?? $course->sections()->create(['title' => 'Lectures', 'sort_order' => 1]);
    }

    public function updateLecture(SaveLectureRequest $request, Course $course, CourseLecture $lecture): RedirectResponse
    {
        $lecture->update($request->lectureAttributes());

        return $this->backTo($course, "lecture-{$lecture->id}", 'Lecture saved.');
    }

    public function destroyLecture(Course $course, CourseLecture $lecture): RedirectResponse
    {
        Gate::authorize('update', $course);

        $paths = $lecture->materials()->pluck('file_path');
        $lecture->delete();
        $this->files->delete($paths);

        return $this->backTo($course, "section-{$lecture->course_section_id}", "Lecture “{$lecture->title}” deleted.");
    }

    public function moveLecture(Request $request, Course $course, CourseLecture $lecture): RedirectResponse
    {
        Gate::authorize('update', $course);
        $this->move($request, $lecture->section->lectures()->get(), $lecture);

        return $this->backTo($course, "lecture-{$lecture->id}");
    }

    public function storeMaterial(SaveMaterialRequest $request, Course $course, CourseLecture $lecture): RedirectResponse
    {
        $isFile = $request->validated('kind') === MaterialKind::File->value;
        $stored = $isFile ? $this->files->storeMaterial($course, $request->file('file')) : [];

        $material = $lecture->materials()->create([
            'kind' => $request->validated('kind'),
            'title' => $request->validated('title') ?? pathinfo($stored['original_name'] ?? 'File', PATHINFO_FILENAME),
            'url' => $isFile ? null : $request->validated('url'),
            ...$stored,
            'sort_order' => (int) $lecture->materials()->max('sort_order') + 1,
        ]);

        return $this->backTo($course, "lecture-{$lecture->id}", "“{$material->title}” added to the lecture.");
    }

    public function destroyMaterial(Course $course, CourseLecture $lecture, LectureMaterial $material): RedirectResponse
    {
        Gate::authorize('update', $course);

        $material->delete();
        $this->files->delete([$material->file_path]);

        return $this->backTo($course, "lecture-{$lecture->id}", "“{$material->title}” removed.");
    }

    /**
     * Swaps an item with its neighbour above or below, renumbering the whole list 0..n first.
     *
     * @param  Collection<int, Model>  $siblings
     */
    private function move(Request $request, Collection $siblings, Model $item): void
    {
        $request->validate(['direction' => ['required', 'in:up,down']]);

        DB::transaction(function () use ($request, $siblings, $item): void {
            $ordered = $siblings->values();
            $index = $ordered->search(fn (Model $sibling): bool => $sibling->is($item));
            $swapWith = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $swapWith < 0 || $swapWith >= $ordered->count()) {
                return;
            }

            [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];
            $ordered->each(function (Model $sibling, int $position): void {
                if ($sibling->getAttribute('sort_order') !== $position) {
                    $sibling->forceFill(['sort_order' => $position])->save();
                }
            });
        });
    }

    private function backTo(Course $course, string $anchor, ?string $message = null): RedirectResponse
    {
        $redirect = redirect()->to(route('instructor.courses.syllabus', $course).'#'.$anchor);

        return $message === null ? $redirect : $redirect->with('success', $message);
    }
}
