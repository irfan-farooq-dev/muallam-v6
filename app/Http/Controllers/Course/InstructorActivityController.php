<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\AssessmentKind;
use App\Enums\Course\ClassSessionStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\SubmissionStatus;
use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Course\GradeSubmissionRequest;
use App\Http\Requests\Course\SaveActivityRequest;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseAssessment;
use App\Models\User;
use App\Services\Course\CourseFiles;
use App\Services\Course\CourseResults;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Instructor studio > Activities: setting assignments, labs, quizzes and vivas, grading what students hand in,
 * and the gradebook.
 */
class InstructorActivityController extends Controller
{
    public function __construct(private CourseFiles $files, private Notifier $notifier, private CourseResults $results) {}

    public function index(Course $course): View
    {
        Gate::authorize('manage', $course);

        return view('courses.instructor.activities.index', [
            'course' => $course,
            'activities' => $course->activities()->with('section:id,title')->withCount([
                'submissions',
                'submissions as graded_count' => fn ($query) => $query->where('status', SubmissionStatus::Graded),
            ])->get(),
            'studentsCount' => $course->approvedStudentsCount(),
            // University classes enter marks by roster row (grid, CSV import).
            'hasRoster' => ! $course->isSelfPaced() && $course->rosterEntries()->exists(),
            'canEdit' => Gate::allows('update', $course),
            'hiddenMarks' => $this->results->hiddenMarks($course),
            'studentsSeeMarks' => $this->results->studentsSeeMarks($course),
        ]);
    }

    public function create(Course $course): View
    {
        Gate::authorize('update', $course);

        return $this->form($course, new CourseActivity(['activity_type' => 'Assignment', 'total_marks' => 10, 'requires_submission' => true, 'is_published' => true]));
    }

    public function store(SaveActivityRequest $request, Course $course): RedirectResponse
    {
        $activity = new CourseActivity($request->activityAttributes());
        $activity->course()->associate($course);
        $activity->sort_order = (int) $course->activities()->max('sort_order') + 1;

        if ($request->hasFile('attachment')) {
            $activity->forceFill($this->files->storeActivityAttachment($course, $request->file('attachment')));
        }

        $activity->save();
        $counted = $this->countInScheme($request, $course);

        // An activity already held is being recorded afterwards: students aren't notified.
        $notifies = $activity->is_published && ! $activity->wasAlreadyHeld();

        if ($notifies) {
            $this->notifier->activityPublished($activity);
        }

        return redirect()->route('instructor.courses.activities.index', $course)->with('success', match (true) {
            $notifies => "“{$activity->title}” is published; your students were notified.",
            $activity->is_published => "“{$activity->title}” is added (it was already held or due, so students weren't notified).",
            default => "“{$activity->title}” saved. Students can't see it until you publish it.",
        }.$counted);
    }

    public function edit(Course $course, CourseActivity $activity): View
    {
        Gate::authorize('manage', $course);

        return $this->form($course, $activity);
    }

    public function update(SaveActivityRequest $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        $wasPublished = $activity->is_published;
        $activity->fill($request->activityAttributes());

        if ($request->boolean('remove_attachment') || $request->hasFile('attachment')) {
            $this->files->delete([$activity->attachment_path]);
            $activity->forceFill(['attachment_path' => null, 'attachment_name' => null]);
        }

        if ($request->hasFile('attachment')) {
            $activity->forceFill($this->files->storeActivityAttachment($course, $request->file('attachment')));
        }

        $activity->save();
        $counted = $this->countInScheme($request, $course);

        if ($activity->is_published && ! $wasPublished && ! $activity->wasAlreadyHeld()) {
            $this->notifier->activityPublished($activity);
        }

        return redirect()->route('instructor.courses.activities.index', $course)->with('success', "“{$activity->title}” saved.".$counted);
    }

    /**
     * Counts the activity's type in the sessional part chosen on the form, unless a part counts it already.
     */
    private function countInScheme(SaveActivityRequest $request, Course $course): string
    {
        $choice = $request->validated('count_in');
        $type = (string) $request->validated('activity_type');
        $parts = $course->assessments()->where('kind', AssessmentKind::Activities)->get();

        if ($choice === null || $course->isSelfPaced() || $parts->contains(fn (CourseAssessment $part): bool => in_array(CourseActivity::typeKey($type), $part->activityTypes(), true))) {
            return '';
        }

        $part = $this->results->countType($course, $type, $choice === 'new' ? null : $parts->firstWhere('id', (int) $choice));

        return " {$type} activities now count in “{$part->name}”".((float) $part->weight > 0 ? '.' : '; set its percentage under Sessional shares on the Results tab.');
    }

    public function destroy(Course $course, CourseActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $course);

        $paths = $activity->submissions()->pluck('file_path')->merge($activity->samplePapers()->pluck('file_path'))->push($activity->attachment_path);
        $activity->delete();
        $this->files->delete($paths);

        return redirect()->route('instructor.courses.activities.index', $course)->with('success', "“{$activity->title}” and its submissions were deleted.");
    }

    public function move(Request $request, Course $course, CourseActivity $activity): RedirectResponse
    {
        Gate::authorize('update', $course);
        $request->validate(['direction' => ['required', 'in:up,down']]);

        DB::transaction(function () use ($request, $course, $activity): void {
            $ordered = $course->activities()->get()->values();
            $index = $ordered->search(fn (CourseActivity $item): bool => $item->is($activity));
            $swapWith = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $swapWith < 0 || $swapWith >= $ordered->count()) {
                return;
            }

            [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];
            $ordered->each(fn (CourseActivity $item, int $position) => $item->sort_order === $position ?: $item->forceFill(['sort_order' => $position])->save());
        });

        return redirect()->route('instructor.courses.activities.index', $course);
    }

    /**
     * Every approved student with what they handed in (or not yet), for grading.
     */
    public function submissions(Course $course, CourseActivity $activity): View
    {
        Gate::authorize('manage', $course);

        $submissions = $activity->submissions()->get()->keyBy('user_id');

        return view('courses.instructor.activities.submissions', [
            'course' => $course,
            'activity' => $activity,
            'students' => $this->students($course),
            'submissions' => $submissions,
            'canEdit' => Gate::allows('update', $course),
        ]);
    }

    /**
     * Marks one student's work. For activities without online hand-in (a viva, an in-class quiz) the record is
     * created here; asking to redo only makes sense for work that was handed in.
     */
    public function grade(GradeSubmissionRequest $request, Course $course, CourseActivity $activity, User $student): RedirectResponse
    {
        abort_unless($activity->course_id === $course->getKey(), 404);
        abort_unless($course->isEnrolledBy($student), 404);

        $asksAgain = $request->validated('action') === 'resubmit';
        $submission = $activity->submissions()->whereBelongsTo($student)->first()
            ?? (new ActivitySubmission)->forceFill(['course_activity_id' => $activity->getKey(), 'user_id' => $student->getKey()]);
        abort_if($asksAgain && ! $submission->exists, 409, 'Nothing was handed in to redo.');

        $submission->forceFill([
            'status' => $asksAgain ? SubmissionStatus::Resubmit : SubmissionStatus::Graded,
            'obtained_marks' => $asksAgain ? $submission->obtained_marks : $request->validated('obtained_marks'),
            'is_absent' => $asksAgain && $submission->is_absent,
            'feedback' => trim((string) $request->validated('feedback')) ?: null,
            'graded_at' => $asksAgain ? $submission->graded_at : now(),
            'graded_by' => $request->user()->getKey(),
        ])->save();

        // The mark is in the notification, so it waits while the activity's marks are hidden.
        if ($asksAgain || ! $activity->marks_hidden) {
            $this->notifier->submissionGraded($submission);
        }

        return redirect()->to(route('instructor.courses.activities.submissions', [$course, $activity]).'#submission-'.$submission->id)
            ->with('success', $asksAgain ? "{$submission->user->name} was asked to redo it." : "{$submission->user->name}'s work is graded.");
    }

    /**
     * Marks of every approved student in every activity that counts (has marks and is published).
     */
    public function gradebook(Course $course): View
    {
        Gate::authorize('manage', $course);

        $activities = $course->activities()->where('is_published', true)->get();
        $marks = ActivitySubmission::query()
            ->whereIn('course_activity_id', $activities->modelKeys())
            ->get()
            ->groupBy('user_id');

        return view('courses.instructor.activities.gradebook', [
            'course' => $course,
            'activities' => $activities,
            'students' => $this->students($course),
            'marks' => $marks,
            'totalMarks' => (float) $activities->sum('total_marks'),
        ]);
    }

    /**
     * The sessional parts made of activities, with their share, for "Counts in" on the form; null without a marks
     * scheme (or in a self-paced course).
     *
     * @return list<array{id: string, name: string, types: list<string>, share: string}>|null
     */
    private function schemeParts(Course $course): ?array
    {
        $assessments = $course->isSelfPaced() ? collect() : $course->assessments()->get();

        if ($assessments->isEmpty()) {
            return null;
        }

        $percentages = CourseResults::sessionalPercentages($assessments);
        $countedTypes = CourseResults::countedTypes($assessments);

        return $assessments->where('kind', AssessmentKind::Activities)->map(fn (CourseAssessment $part): array => [
            'id' => (string) $part->id,
            'name' => $part->name,
            // Typed in the form as one or many: "lab", "labs".
            'types' => collect($countedTypes[$part->id])->flatMap(fn (string $type): array => [$type, Str::plural($type)])->unique()->values()->all(),
            'share' => CourseAssessment::number($percentages[$part->id]).'% of the sessional, '.CourseAssessment::number((float) $part->weight).' marks',
        ])->values()->all();
    }

    private function form(Course $course, CourseActivity $activity): View
    {
        return view('courses.instructor.activities.form', [
            'course' => $course,
            'activity' => $activity,
            'sections' => $course->sections()->get(['id', 'title']),
            'classes' => $course->isSelfPaced() ? collect() : $course->classSessions()
                ->where(fn ($query) => $query->where('status', ClassSessionStatus::Scheduled)->orWhere('id', $activity->course_class_session_id))
                ->get(['id', 'held_on', 'starts_at', 'ends_at']),
            'posts' => $course->instructor->posts()->where('status', '!=', PostStatus::Draft)->latest('updated_at')->get(['id', 'title', 'status']),
            'typeSuggestions' => SaveActivityRequest::TYPE_SUGGESTIONS,
            'schemeParts' => $this->schemeParts($course),
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function students(Course $course): Collection
    {
        return User::query()
            ->whereIn('id', $course->enrollments()->where('status', EnrollmentStatus::Approved)->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'slug', 'avatar']);
    }
}
