<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseReview;
use App\Services\Course\CourseRatings;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Reviews on the course page: a student rates the course (and can change or delete their review), the instructor
 * replies once in public, and admins hide reviews that break the rules.
 */
class CourseReviewController extends Controller
{
    public function __construct(private readonly CourseRatings $ratings, private readonly Notifier $notifier) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        abort_unless($this->ratings->canReview($request->user(), $course), 403, 'Only students who have started the course can review it.');

        $validated = $request->validateWithBag('review', [
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:'.CourseReview::BODY_MAX],
        ], ['rating.required' => 'Choose from 1 to 5 stars.', 'rating.between' => 'Choose from 1 to 5 stars.']);

        $review = $course->reviews()->whereBelongsTo($request->user())->first() ?? $course->reviews()->make();
        $review->user_id = $request->user()->getKey();
        $isNew = ! $review->exists;
        $review->fill(['rating' => $validated['rating'], 'body' => trim((string) ($validated['body'] ?? '')) ?: null])->save();
        $this->ratings->refresh($course);

        if ($isNew) {
            $this->notifier->courseReviewed($review);
        }

        return redirect()->to(route('courses.show', $course).'#reviews')->with('success', $isNew ? 'Thanks for your review!' : 'Your review is updated.');
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $review = $course->reviews()->whereBelongsTo($request->user())->firstOrFail();
        $review->delete();
        $this->ratings->refresh($course);

        return redirect()->to(route('courses.show', $course).'#reviews')->with('success', 'Your review is deleted.');
    }

    /**
     * The instructor's public reply (saving an empty one removes it).
     */
    public function reply(Request $request, Course $course, CourseReview $review): RedirectResponse
    {
        Gate::authorize('update', $course);

        $validated = $request->validateWithBag('reply-'.$review->getKey(), ['instructor_reply' => ['nullable', 'string', 'max:'.CourseReview::REPLY_MAX]]);
        $reply = trim((string) ($validated['instructor_reply'] ?? '')) ?: null;
        $isFirstReply = $review->instructor_reply === null && $reply !== null;

        $review->forceFill(['instructor_reply' => $reply, 'replied_at' => $reply ? ($review->replied_at ?? now()) : null])->save();

        if ($isFirstReply) {
            $this->notifier->reviewReplied($review);
        }

        return redirect()->to(route('courses.show', $course).'#review-'.$review->getKey())->with('success', $reply ? 'Your reply is saved.' : 'Your reply is removed.');
    }

    /**
     * Admins hide a review (or show it again); hidden reviews don't count towards the rating.
     */
    public function hide(Request $request, Course $course, CourseReview $review): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $review->forceFill(['is_hidden' => ! $review->is_hidden])->save();
        $this->ratings->refresh($course);

        return redirect()->to(route('courses.show', $course).'#review-'.$review->getKey())->with('success', $review->is_hidden ? 'The review is hidden.' : 'The review is shown again.');
    }
}
