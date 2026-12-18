<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\NotificationKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveCourseRequest;
use App\Http\Requests\Course\SuggestCourseCategoryRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Services\Course\CourseDuplicator;
use App\Services\Course\CourseFiles;
use App\Services\Course\CourseReadiness;
use App\Services\Course\CourseSlugGenerator;
use App\Services\Course\CourseThumbnailProcessor;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio (member area > Teaching): a member's own courses, from draft to "sent for review".
 * Admins approve courses in Admin > Courses.
 */
class InstructorCourseController extends Controller
{
    public function __construct(
        private CourseReadiness $readiness,
        private CourseThumbnailProcessor $thumbnails,
        private Notifier $notifier,
        private CourseFiles $files,
    ) {}

    public function index(Request $request): View
    {
        return view('courses.instructor.index', [
            'courses' => $request->user()->taughtCourses()
                ->with('category:id,name')
                ->withCount(['enrollments as students_count' => fn ($query) => $query->where('status', EnrollmentStatus::Approved)])
                ->latest('updated_at')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Course(['is_free' => true, 'currency' => 'PKR', 'min_students' => 1]));
    }

    public function store(SaveCourseRequest $request, CourseSlugGenerator $slugs): RedirectResponse
    {
        $course = new Course($this->attributes($request));
        $course->instructor()->associate($request->user());
        $course->slug = $slugs->generate($course->title);
        $course->status = CourseStatus::Draft;

        if ($request->hasFile('thumbnail')) {
            $course->thumbnail = $this->thumbnails->store($request->user(), $request->file('thumbnail'));
        }

        $course->save();

        return $this->afterSave($request, $course, 'Course saved as a draft.');
    }

    public function edit(Course $course): View
    {
        Gate::authorize('manage', $course);

        return $this->form($course);
    }

    public function update(SaveCourseRequest $request, Course $course): RedirectResponse
    {
        $course->fill($this->attributes($request, $course));
        $startDateMoved = $course->isDirty('start_date') && $course->isListed() && $course->start_date !== null;

        if ($request->boolean('remove_thumbnail') || $request->hasFile('thumbnail')) {
            $this->thumbnails->delete($course->thumbnail);
            $course->thumbnail = null;
        }

        if ($request->hasFile('thumbnail')) {
            $course->thumbnail = $this->thumbnails->store($course->instructor, $request->file('thumbnail'));
        }

        $course->save();

        if ($startDateMoved) {
            $this->notifier->courseChanged(
                $course,
                NotificationKind::CourseRescheduled,
                "“{$course->title}” now starts on {$course->start_date->format('j M Y')}",
                statuses: [EnrollmentStatus::Approved, EnrollmentStatus::Pending],
            );
        }

        return $this->afterSave($request, $course, 'Course saved.');
    }

    /**
     * Sends a draft to the admins for review, if it has everything a listing needs.
     */
    public function submit(Course $course): RedirectResponse
    {
        Gate::authorize('submit', $course);

        return $this->sendForReview($course) ?? redirect()->route('instructor.courses.index')
            ->with('success', "“{$course->title}” was sent for review. You'll be notified when an admin approves it.");
    }

    /**
     * A new draft with the same details and content, opened for editing (e.g. the public self-paced version of a
     * university class).
     */
    public function duplicate(Course $course, CourseDuplicator $duplicator): RedirectResponse
    {
        Gate::authorize('duplicate', $course);

        $copy = $duplicator->duplicate($course);

        return redirect()->route('instructor.courses.edit', $copy)->with('success',
            'This is a copy of “'.$course->title.'”: a new draft with the same details, lessons, materials, activities and quizzes. '
            .'Set its format, joining and dates, then send it for review.');
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('delete', $course);

        $privateFiles = $this->files->pathsOfCourse($course);
        $this->thumbnails->delete($course->thumbnail);
        $course->delete();
        $this->files->delete($privateFiles);

        return redirect()->route('instructor.courses.index')->with('success', "Course “{$course->title}” deleted.");
    }

    /**
     * Suggests a new course category from the course form. Sent in the background (JSON), so the form keeps its changes.
     */
    public function suggestCategory(SuggestCourseCategoryRequest $request): JsonResponse|RedirectResponse
    {
        $pending = CourseCategory::suggested()->where('suggested_by', $request->user()->getKey())->count();

        if ($pending >= SuggestCourseCategoryRequest::PENDING_MAX) {
            $message = 'You already have '.SuggestCourseCategoryRequest::PENDING_MAX.' suggestions waiting for an admin. Please wait until they are reviewed.';

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'errors' => ['category_name' => [$message]]], 422)
                : back()->withErrors(['category_name' => $message], 'suggestCategory');
        }

        $category = new CourseCategory([
            'name' => $request->validated('category_name'),
            'slug' => Str::slug($request->validated('category_name')),
            'description' => $request->validated('category_description'),
        ]);
        $category->is_active = false;
        $category->suggested_by = $request->user()->getKey();
        $category->sort_order = (int) CourseCategory::max('sort_order') + 1;
        $category->save();

        $this->notifier->courseCategorySuggested($category);

        $message = "Thanks! “{$category->name}” was sent to the admins. Once it is approved you can choose it; you'll get a notification.";

        return $request->expectsJson()
            ? response()->json(['message' => $message], 201)
            : back()->with('success', $message);
    }

    private function form(Course $course): View
    {
        return view('courses.instructor.form', [
            'course' => $course,
            'categories' => CourseCategory::active()
                ->when($course->course_category_id, fn ($query) => $query->orWhere('id', $course->course_category_id))
                ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'is_active']),
            'currencies' => config('muallam.course_currencies'),
            'missing' => $course->exists && $course->status === CourseStatus::Draft ? $this->readiness->missing($course) : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(SaveCourseRequest $request, ?Course $course = null): array
    {
        $attributes = $request->safe()->except(['thumbnail', 'remove_thumbnail', 'is_invite_only']);

        // Invite-only with no code typed: keep the current code, or make a new one.
        if ($request->validated('is_invite_only') && $attributes['join_code'] === null) {
            $attributes['join_code'] = $course?->join_code ?? Str::upper(Str::password(6, symbols: false));
        }

        return $attributes;
    }

    /**
     * "Save and send for review" also submits the draft; otherwise back to the form.
     */
    private function afterSave(SaveCourseRequest $request, Course $course, string $saved): RedirectResponse
    {
        if ($request->input('action') === 'submit' && Gate::allows('submit', $course)) {
            return $this->sendForReview($course) ?? redirect()->route('instructor.courses.index')
                ->with('success', "“{$course->title}” was saved and sent for review. You'll be notified when an admin approves it.");
        }

        return redirect()->route('instructor.courses.edit', $course)->with('success', $saved);
    }

    /**
     * Null when sent; otherwise a redirect back to the form listing what is still missing.
     */
    private function sendForReview(Course $course): ?RedirectResponse
    {
        $missing = $this->readiness->missing($course);

        if ($missing !== []) {
            return redirect()->route('instructor.courses.edit', $course)
                ->with('error', 'The course was saved as a draft. Before it can be sent for review: '.implode(' ', $missing));
        }

        $course->forceFill(['status' => CourseStatus::PendingReview])->save();
        $this->notifier->courseSubmitted($course);

        return null;
    }
}
