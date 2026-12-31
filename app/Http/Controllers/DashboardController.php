<?php

namespace App\Http\Controllers;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\PostStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Post;
use App\Models\User;
use App\Services\Course\ClassroomPages;
use App\Services\Course\SuggestedCourses;
use App\Services\Course\TeachingChecklist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const RECENT_POSTS = 5;

    private const TAUGHT_COURSES = 5;

    public function __invoke(Request $request, TeachingChecklist $checklist, SuggestedCourses $suggestions, ClassroomPages $pages): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('member.dashboard', [
            'suggestedCourses' => $suggestions->for($user),
            'taughtCourses' => $this->taughtCourses($user),
            'courses' => $this->courses($user, $pages),
            'teaching' => $checklist->for($user),
            'stats' => $this->postStats($user),
            'adminEditedPosts' => $user->posts()
                ->whereHas('adminEdits', fn (Builder $query) => $query->whereNull('resolved_at'))
                ->latest('updated_at')
                ->get(['id', 'title', 'slug']),
            'recentPosts' => $user->posts()
                ->with('category:id,name')
                ->latest('updated_at')
                ->latest('id')
                ->take(self::RECENT_POSTS)
                ->get(),
        ]);
    }

    /**
     * The courses they teach: running and open ones first, then drafts, then completed ones; the latest changed first.
     *
     * @return Collection<int, Course>
     */
    private function taughtCourses(User $user): Collection
    {
        return $user->taughtCourses()
            ->whereNotIn('status', [CourseStatus::Cancelled, CourseStatus::Archived])
            ->withCount(['enrollments as students_count' => fn (Builder $query) => $query->where('status', EnrollmentStatus::Approved)])
            ->latest('updated_at')
            ->latest('id')
            ->get()
            ->sortBy(fn (Course $course): int => match ($course->status) {
                CourseStatus::Enrolling, CourseStatus::InProgress => 0,
                CourseStatus::Completed => 2,
                default => 1,
            })
            ->take(self::TAUGHT_COURSES)
            ->values()
            ->toBase();
    }

    /**
     * The courses they are enrolled in, current ones first, with the classroom pages they can open.
     *
     * @return Collection<int, array{enrollment: CourseEnrollment, pages: list<array{key: string, label: string, icon: string, url: string}>}>
     */
    private function courses(User $user, ClassroomPages $pages): Collection
    {
        $enrollments = $user->courseEnrollments()
            ->where('status', EnrollmentStatus::Approved)
            ->with('course.instructor:id,name')
            ->latest('approved_at')
            ->latest('id')
            ->get();

        return $enrollments->filter->isCurrent()
            ->concat($enrollments->filter(fn (CourseEnrollment $enrollment): bool => $enrollment->isFinished() && $enrollment->course->isListed()))
            ->toBase()
            ->map(fn (CourseEnrollment $enrollment): array => ['enrollment' => $enrollment, 'pages' => $pages->for($enrollment->course, $user)])
            ->values();
    }

    /**
     * Counts of the user's posts by visibility, plus totals of their engagement counters, in one query.
     *
     * @return array{total: int, published: int, scheduled: int, drafts: int, private: int, views: int, likes: int, comments: int}
     */
    private function postStats(User $user): array
    {
        $now = now();
        $published = PostStatus::Published->value;

        $row = Post::query()->whereBelongsTo($user)->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status = ? and published_at <= ? then 1 else 0 end) as published', [$published, $now])
            ->selectRaw('sum(case when status = ? and published_at > ? then 1 else 0 end) as scheduled', [$published, $now])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as drafts', [PostStatus::Draft->value])
            ->selectRaw('sum(case when status in (?, ?) then 1 else 0 end) as private', [PostStatus::Private->value, PostStatus::Restricted->value])
            ->selectRaw('sum(views_count) as views')
            ->selectRaw('sum(likes_count) as likes')
            ->selectRaw('sum(comments_count) as comments')
            ->first();

        return array_map(fn (mixed $value): int => (int) $value, (array) $row);
    }
}
