{{--
    Course page > Reviews: the average, the signed-in student's own review form, and the reviews with the instructor's
    replies. Admins also see hidden reviews (marked) and can hide or show them.
--}}
@php
    $reviewErrors = $errors->getBag('review');
    $isAdmin = auth()->user()?->isAdmin() ?? false;
    $canReply = auth()->user()?->can('update', $course) ?? false;
@endphp
<section class="mt-5" id="reviews" aria-labelledby="reviews-title">
    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <h2 class="h5 mb-0" id="reviews-title">Reviews</h2>
        @if ($course->rating_count > 0)
            <x-star-rating :value="$course->rating_average" :count="$course->rating_count" />
        @endif
    </div>

    @if ($canReview)
        <div class="card mb-4" data-review-form x-data="{ rating: {{ (int) old('rating', $myReview?->rating ?? 0) }}, hover: 0, editing: @js($myReview === null || $reviewErrors->any()) }">
            <div class="card-body">
                @if ($myReview)
                    <div class="d-flex flex-wrap align-items-center gap-2" x-show="!editing">
                        <span class="me-auto small">You rated this course <x-star-rating :value="$myReview->rating" class="ms-1" /></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = true"><i class="bi bi-pencil me-1"></i>Edit your review</button>
                        <form method="POST" action="{{ route('courses.reviews.destroy', $course) }}" data-confirm="Delete your review?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                @endif
                <form method="POST" action="{{ route('courses.reviews.store', $course) }}" x-show="editing" @if ($myReview && ! $reviewErrors->any()) x-cloak @endif>
                    @csrf
                    <div class="fw-semibold mb-1">{{ $myReview ? 'Edit your review' : 'How was this course?' }}</div>
                    <div class="star-input mb-2" role="radiogroup" aria-label="Your rating" @mouseleave="hover = 0">
                        @for ($star = 1; $star <= 5; $star++)
                            <label class="star-input-option" @mouseenter="hover = {{ $star }}">
                                <input type="radio" name="rating" value="{{ $star }}" class="visually-hidden" x-model.number="rating" @checked((int) old('rating', $myReview?->rating) === $star)>
                                <i class="bi" :class="(hover || rating) >= {{ $star }} ? 'bi-star-fill' : 'bi-star'" aria-hidden="true"></i>
                                <span class="visually-hidden">{{ $star }} {{ \Illuminate\Support\Str::plural('star', $star) }}</span>
                            </label>
                        @endfor
                    </div>
                    <div class="field-error">{{ $reviewErrors->first('rating') }}</div>
                    <label for="review-body" class="visually-hidden">Your review</label>
                    <textarea id="review-body" name="body" rows="3" maxlength="{{ \App\Models\Course\CourseReview::BODY_MAX }}" class="form-control"
                              placeholder="What did you like? What could be better? (optional)">{{ old('body', $myReview?->body) }}</textarea>
                    <div class="field-error">{{ $reviewErrors->first('body') }}</div>
                    <div class="mt-2 d-flex gap-2">
                        <button type="submit" class="btn btn-accent btn-sm">{{ $myReview ? 'Save' : 'Post your review' }}</button>
                        @if ($myReview)
                            <button type="button" class="btn btn-link btn-sm text-secondary" @click="editing = false">Cancel</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    @elseif ($course->isEnrolledBy(auth()->user()) && ! $myReview)
        <p class="small text-secondary">You can review the course once you've started it.</p>
    @endif

    @if ($reviews->isEmpty())
        <p class="text-secondary">No reviews yet.</p>
    @else
        <div class="course-reviews">
            @foreach ($reviews as $review)
                <article @class(['course-review py-3', 'opacity-50' => $review->is_hidden]) id="review-{{ $review->id }}" data-review="{{ $review->id }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <x-user-avatar :user="$review->user" :size="32" />
                        <span class="fw-semibold">{{ $review->user->name }}</span>
                        <x-star-rating :value="$review->rating" class="small" />
                        <span class="small text-secondary"><x-local-time :at="$review->created_at" format="date" /></span>
                        @if ($review->is_hidden)
                            <span class="badge bg-label-secondary">Hidden</span>
                        @endif
                        @if ($isAdmin)
                            <form method="POST" action="{{ route('courses.reviews.hide', [$course, $review]) }}" class="ms-auto">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-link text-secondary p-0">{{ $review->is_hidden ? 'Show' : 'Hide' }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($review->body)
                        <div class="small">{!! nl2br(e($review->body)) !!}</div>
                    @endif

                    @if ($review->instructor_reply)
                        <div class="course-review-reply small mt-2 ms-4 p-2 rounded">
                            <div class="fw-semibold"><i class="bi bi-reply me-1"></i>{{ $course->instructor->name }} replied</div>
                            {!! nl2br(e($review->instructor_reply)) !!}
                        </div>
                    @endif

                    @if ($canReply)
                        @php($replyErrors = $errors->getBag('reply-'.$review->id))
                        <div x-data="{ open: @js($replyErrors->any()) }" class="ms-4 mt-1">
                            <button type="button" class="btn btn-link btn-sm p-0" x-show="!open" @click="open = true">{{ $review->instructor_reply ? 'Edit your reply' : 'Reply' }}</button>
                            <form method="POST" action="{{ route('courses.reviews.reply', [$course, $review]) }}" x-show="open" x-cloak>
                                @csrf
                                <label for="reply-{{ $review->id }}" class="visually-hidden">Reply to {{ $review->user->name }}</label>
                                <textarea id="reply-{{ $review->id }}" name="instructor_reply" rows="2" maxlength="{{ \App\Models\Course\CourseReview::REPLY_MAX }}" class="form-control form-control-sm"
                                          placeholder="Your public reply (leave empty to remove it)">{{ $review->instructor_reply }}</textarea>
                                <div class="field-error">{{ $replyErrors->first('instructor_reply') }}</div>
                                <div class="mt-1 d-flex gap-2">
                                    <button type="submit" class="btn btn-sm btn-outline-accent">Save reply</button>
                                    <button type="button" class="btn btn-sm btn-link text-secondary" @click="open = false">Cancel</button>
                                </div>
                            </form>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        {{ $reviews->links() }}
    @endif
</section>
