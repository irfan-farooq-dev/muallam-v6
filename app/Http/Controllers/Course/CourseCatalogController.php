<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseCategory;
use App\Services\Course\CoursePricing;
use App\Services\Course\CourseProgress;
use App\Services\Course\CourseRatings;
use App\Services\Payments\StripeCheckout;
use App\Support\JoinReturn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Public course pages: the list (/courses) and each course's page (/courses/{slug}).
 */
class CourseCatalogController extends Controller
{
    private const PER_PAGE = 12;

    private const UPDATES_SHOWN = 5;

    private const REVIEWS_PER_PAGE = 10;

    public function index(Request $request): View
    {
        $categories = CourseCategory::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'slug']);
        $category = $categories->firstWhere('slug', (string) $request->query('category'));
        $price = in_array($request->query('price'), ['free', 'paid'], true) ? (string) $request->query('price') : '';
        $format = CourseDeliveryMode::tryFrom((string) $request->query('format'));
        $search = trim((string) $request->query('q'));

        $courses = Course::listed()
            // Invite-only courses (a class taught elsewhere) are reached through their join link, not the list.
            ->whereNull('join_code')
            ->with(['instructor:id,name,slug,avatar,is_bio_public', 'category:id,name,slug'])
            ->when($category, fn (Builder $query) => $query->whereBelongsTo($category, 'category'))
            ->when($price === 'free', fn (Builder $query) => $query->where('is_free', true))
            ->when($price === 'paid', fn (Builder $query) => $query->where('is_free', false))
            ->when($format, fn (Builder $query) => $query->where('delivery_mode', $format->value))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $match) => $match->where('title', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('summary', 'like', $like));
            })
            // Featured first, then courses starting soonest; finished ones last.
            ->orderByDesc('is_featured')
            ->orderByRaw("case when status = 'completed' then 1 else 0 end")
            ->orderByRaw('start_date is null')
            ->orderBy('start_date')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('courses.index', [
            'courses' => $courses,
            'categories' => $categories,
            'filters' => ['category' => $category?->slug ?? '', 'price' => $price, 'format' => $format->value ?? '', 'q' => $search],
        ]);
    }

    public function show(Request $request, Course $course, CourseProgress $progress, CoursePricing $pricing, StripeCheckout $stripe, CourseRatings $ratings): View
    {
        // Not listed (draft, waiting, cancelled, archived): "not found" for everyone but its instructor and admins.
        abort_unless(Gate::allows('view', $course), 404);
        // Invite-only (a university class): only for people invited with the join link or code, and those in it.
        abort_unless($course->isOpenTo($request->user(), (string) $request->query('code', '')), 404);
        JoinReturn::remember($request, $course);

        $enrollment = $request->user() ? $course->enrollments()->whereBelongsTo($request->user())->first() : null;

        return view('courses.show', [
            'course' => $course->load(['instructor', 'category', 'sections.lectures.materials', 'sections.lectures.post:id,title,slug,status']),
            'studentsCount' => $course->enrollments()->where('status', EnrollmentStatus::Approved)->count(),
            'canManage' => $request->user()?->can('manage', $course) ?? false,
            'enrollment' => $enrollment,
            'progressSummary' => $enrollment?->status === EnrollmentStatus::Approved ? $progress->summary($enrollment) : null,
            // The price with a promo code from the link (?promo=CODE) or a sale running now.
            'quote' => $pricing->quote($course, (string) $request->old('promo_code', $request->query('promo', ''))),
            'cardPayments' => $stripe->isConfigured(),
            'updates' => $course->updates()->limit(self::UPDATES_SHOWN)->get(),
            'reviews' => $course->reviews()
                ->with('user:id,name,slug,avatar')
                ->when(! $request->user()?->isAdmin(), fn ($query) => $query->visible())
                ->latest()
                ->paginate(self::REVIEWS_PER_PAGE, pageName: 'reviews')
                ->withQueryString()
                ->fragment('reviews'),
            'myReview' => $request->user() ? $course->reviews()->whereBelongsTo($request->user())->first() : null,
            'canReview' => $ratings->canReview($request->user(), $course),
        ]);
    }
}
