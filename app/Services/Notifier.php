<?php

namespace App\Services;

use App\Enums\Course\ChangeRequestStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\SubmissionStatus;
use App\Enums\NotificationKind;
use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseCertificate;
use App\Models\Course\CourseChangeRequest;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseQuestion;
use App\Models\Course\CourseQuestionReply;
use App\Models\Course\CourseReview;
use App\Models\Post;
use App\Models\PostShareLink;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Decides who hears about what, and words it. Nobody is told about their own actions,
 * and nobody gets two notifications for the same event.
 */
class Notifier
{
    private const EXCERPT_LENGTH = 120;

    /**
     * "Ali liked your post". Further likes before the author reads it update the same notification
     * ("Ali and 2 others liked your post") instead of adding more.
     */
    public function postLiked(User $liker, Post $post): void
    {
        $author = $post->user;

        if ($author === null || $author->is($liker)) {
            return;
        }

        $existing = $this->unreadAbout($author, NotificationKind::PostLiked, $post);
        $actorIds = array_values(array_unique([$liker->getKey(), ...($existing?->data['actor_ids'] ?? [])]));
        $others = count($actorIds) - 1;
        $who = $liker->name.match (true) {
            $others === 0 => '',
            $others === 1 => ' and 1 other',
            default => " and {$others} others",
        };

        $notification = new SiteNotification(
            NotificationKind::PostLiked,
            "{$who} liked your post “{$post->title}”",
            url: $this->path('posts.show', $post),
            extra: ['post_id' => $post->getKey(), 'actor_ids' => $actorIds],
        );

        $this->sendOrReplace($author, $notification, $existing);
    }

    /**
     * A new comment or reply: the replied-to writer, the post's author and the admins each hear about it once.
     */
    public function commentPosted(Comment $comment): void
    {
        $comment->loadMissing(['user', 'post.user', 'parent.user']);
        $actor = $comment->user;
        $post = $comment->post;
        $excerpt = Str::limit($comment->body, self::EXCERPT_LENGTH);
        $url = $this->path('posts.show', $post).'#comment-'.$comment->getKey();
        $told = [$actor->getKey()];

        $parentWriter = $comment->parent?->user;
        if ($parentWriter && ! in_array($parentWriter->getKey(), $told, true)) {
            $parentWriter->notify(new SiteNotification(
                NotificationKind::CommentReplied,
                "{$actor->name} replied to your comment on “{$post->title}”",
                $excerpt,
                $url,
                ['post_id' => $post->getKey(), 'comment_id' => $comment->getKey()],
            ));
            $told[] = $parentWriter->getKey();
        }

        $author = $post->user;
        if ($author && ! in_array($author->getKey(), $told, true)) {
            $author->notify(new SiteNotification(
                NotificationKind::PostCommented,
                "{$actor->name} ".($comment->parent_id ? 'replied to a comment' : 'commented').' on your post “'.$post->title.'”',
                $excerpt,
                $url,
                ['post_id' => $post->getKey(), 'comment_id' => $comment->getKey()],
            ));
            $told[] = $author->getKey();
        }

        foreach ($this->admins($told) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::NewComment,
                "{$actor->name} ".($comment->parent_id ? 'replied' : 'commented').' on “'.$post->title.'”',
                $excerpt,
                $this->path('admin.comments.index', ['post' => $post->getKey()]),
                ['post_id' => $post->getKey(), 'comment_id' => $comment->getKey()],
            ));
        }
    }

    /**
     * Admins hear about every message from the contact page.
     */
    public function contactMessageReceived(ContactMessage $message): void
    {
        foreach ($this->admins(array_filter([$message->user_id])) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::ContactMessage,
                "New message from {$message->name}: {$message->subject->label()}",
                Str::limit($message->message, self::EXCERPT_LENGTH),
                $this->path('admin.messages.show', $message),
                ['contact_message_id' => $message->getKey()],
            ));
        }
    }

    public function memberRegistered(User $member): void
    {
        foreach ($this->admins([$member->getKey()]) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::MemberRegistered,
                "New member: {$member->name}",
                $member->email,
                $this->path('admin.users.edit', $member),
                ['user_id' => $member->getKey()],
            ));
        }
    }

    /**
     * Tells admins when a post goes live or is scheduled. Call only when it was not published before this save.
     */
    public function postPublished(Post $post, User $actor): void
    {
        $post->loadMissing('user');
        $message = $post->isScheduled()
            ? "{$post->user->name} scheduled “{$post->title}” to go live later"
            : "{$post->user->name} published “{$post->title}”";

        foreach ($this->admins([$actor->getKey()]) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::PostPublished,
                $message,
                $post->summary ? Str::limit($post->summary, self::EXCERPT_LENGTH) : null,
                $this->path('posts.show', $post),
                ['post_id' => $post->getKey()],
            ));
        }
    }

    /**
     * Repeated admin edits before the author looks update one notification.
     */
    public function postEditedByAdmin(Post $post, User $admin): void
    {
        $author = $post->user;

        if ($author === null || $author->is($admin)) {
            return;
        }

        $this->sendOrReplace($author, new SiteNotification(
            NotificationKind::PostEditedByAdmin,
            "An admin edited your post “{$post->title}”",
            'See the highlighted changes.',
            $this->path('posts.changes', $post),
            ['post_id' => $post->getKey()],
        ), $this->unreadAbout($author, NotificationKind::PostEditedByAdmin, $post));
    }

    public function postUnpublishedByAdmin(Post $post, User $admin): void
    {
        $author = $post->user;

        if ($author === null || $author->is($admin)) {
            return;
        }

        $author->notify(new SiteNotification(
            NotificationKind::PostUnpublishedByAdmin,
            "An admin unpublished your post “{$post->title}”",
            'It is a draft again; only you can see it.',
            $this->path('posts.edit', $post),
            ['post_id' => $post->getKey()],
        ));
    }

    /**
     * Sent before the post is deleted; the notification links to the author's post list.
     */
    public function postDeletedByAdmin(Post $post, User $admin): void
    {
        $author = $post->user;

        if ($author === null || $author->is($admin)) {
            return;
        }

        $author->notify(new SiteNotification(
            NotificationKind::PostDeletedByAdmin,
            "An admin deleted your post “{$post->title}”",
            url: $this->path('posts.mine'),
        ));
    }

    /**
     * Only admins acting on someone else's comment; a post's author hiding comments on their own post is not announced.
     */
    public function commentHiddenByAdmin(Comment $comment, User $actor): void
    {
        $comment->loadMissing(['user', 'post']);

        if (! $actor->isAdmin() || $comment->user->is($actor)) {
            return;
        }

        $comment->user->notify(new SiteNotification(
            NotificationKind::CommentHiddenByAdmin,
            "An admin hid your comment on “{$comment->post->title}”",
            Str::limit($comment->body, self::EXCERPT_LENGTH),
            $this->path('posts.show', $comment->post).'#comment-'.$comment->getKey(),
            ['post_id' => $comment->post_id, 'comment_id' => $comment->getKey()],
        ));
    }

    public function commentDeletedByAdmin(Comment $comment, User $actor): void
    {
        $comment->loadMissing(['user', 'post']);

        if (! $actor->isAdmin() || $comment->user->is($actor)) {
            return;
        }

        $comment->user->notify(new SiteNotification(
            NotificationKind::CommentDeletedByAdmin,
            "An admin deleted your comment on “{$comment->post->title}”",
            Str::limit($comment->body, self::EXCERPT_LENGTH),
            $this->path('posts.show', $comment->post),
            ['post_id' => $comment->post_id],
        ));
    }

    /**
     * An instructor sent a course for review: admins hear about it (not the instructor, if they are an admin).
     */
    public function courseSubmitted(Course $course): void
    {
        $course->loadMissing('instructor');

        foreach ($this->admins([$course->instructor_id]) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::CourseSubmitted,
                "{$course->instructor->name} sent the course “{$course->title}” for review",
                $course->summary ? Str::limit($course->summary, self::EXCERPT_LENGTH) : null,
                $this->path('admin.courses.show', $course),
                ['course_id' => $course->getKey()],
            ));
        }
    }

    public function courseApproved(Course $course, User $admin): void
    {
        if ($course->instructor === null || $course->instructor->is($admin)) {
            return;
        }

        $course->instructor->notify(new SiteNotification(
            NotificationKind::CourseApproved,
            "Your course “{$course->title}” was approved and is now listed",
            url: $this->path('courses.show', $course),
            extra: ['course_id' => $course->getKey()],
        ));
    }

    /**
     * An admin sent a course back to its instructor with a note on what to change.
     */
    public function courseReturned(Course $course, User $admin): void
    {
        if ($course->instructor === null || $course->instructor->is($admin)) {
            return;
        }

        $course->instructor->notify(new SiteNotification(
            NotificationKind::CourseReturned,
            "Your course “{$course->title}” needs changes before it can be listed",
            $course->review_note ? Str::limit($course->review_note, self::EXCERPT_LENGTH) : null,
            $this->path('instructor.courses.edit', $course),
            ['course_id' => $course->getKey()],
        ));
    }

    public function courseCategorySuggested(CourseCategory $category): void
    {
        $category->loadMissing('suggestedBy');

        foreach ($this->admins(array_filter([$category->suggested_by])) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::CourseCategorySuggested,
                ($category->suggestedBy?->name ?? 'A member')." suggested the course category “{$category->name}”",
                $category->description,
                $this->path('admin.course-categories.index'),
                ['course_category_id' => $category->getKey()],
            ));
        }
    }

    public function courseCategoryApproved(CourseCategory $category, User $admin): void
    {
        $member = $category->suggestedBy;

        if ($member === null || $member->is($admin)) {
            return;
        }

        $member->notify(new SiteNotification(
            NotificationKind::CourseCategoryApproved,
            "Your suggested course category “{$category->name}” was approved",
            url: $this->path('instructor.courses.index'),
            extra: ['course_category_id' => $category->getKey()],
        ));
    }

    /**
     * A student joined (free course) or asked to join (paid course, waiting for approval): the instructor hears.
     */
    public function enrollmentCreated(CourseEnrollment $enrollment): void
    {
        $enrollment->loadMissing(['user', 'course.instructor']);
        $course = $enrollment->course;
        $isPending = $enrollment->status === EnrollmentStatus::Pending;

        $course->instructor?->notify(new SiteNotification(
            $isPending ? NotificationKind::EnrollmentRequested : NotificationKind::StudentEnrolled,
            $isPending
                ? "{$enrollment->user->name} asked to join your course “{$course->title}”"
                : "{$enrollment->user->name} enrolled in your course “{$course->title}”",
            $isPending && $enrollment->payment_reference ? 'Payment reference: '.Str::limit($enrollment->payment_reference, 80) : null,
            $this->path('instructor.courses.students', $course),
            ['course_id' => $course->getKey(), 'enrollment_id' => $enrollment->getKey()],
        ));
    }

    public function enrollmentApproved(CourseEnrollment $enrollment): void
    {
        $enrollment->loadMissing(['user', 'course']);

        $enrollment->user?->notify(new SiteNotification(
            NotificationKind::EnrollmentApproved,
            "You're enrolled in “{$enrollment->course->title}”",
            url: $this->path('classroom.show', $enrollment->course),
            extra: ['course_id' => $enrollment->course_id],
        ));
    }

    public function enrollmentRejected(CourseEnrollment $enrollment): void
    {
        $enrollment->loadMissing(['user', 'course']);

        $enrollment->user?->notify(new SiteNotification(
            NotificationKind::EnrollmentRejected,
            "Your request to join “{$enrollment->course->title}” was not accepted",
            $enrollment->note ? Str::limit($enrollment->note, self::EXCERPT_LENGTH) : null,
            $this->path('courses.show', $enrollment->course),
            ['course_id' => $enrollment->course_id],
        ));
    }

    /**
     * Tells a course's students (approved, and for cancellations also those still waiting) about a change.
     *
     * @param  list<EnrollmentStatus>  $statuses
     * @param  string|null  $route  The page it opens; the classroom by default.
     */
    public function courseChanged(Course $course, NotificationKind $kind, string $message, ?string $excerpt = null, array $statuses = [EnrollmentStatus::Approved], ?string $route = null): void
    {
        $students = User::query()
            ->whereIn('id', $course->enrollments()->whereIn('status', $statuses)->select('user_id'))
            ->get();
        $url = $this->path($route ?? ($kind === NotificationKind::CourseCancelled ? 'courses.show' : 'classroom.show'), $course);

        foreach ($students as $student) {
            $student->notify(new SiteNotification($kind, $message, $excerpt, $url, ['course_id' => $course->getKey()]));
        }
    }

    public function activityPublished(CourseActivity $activity): void
    {
        $activity->loadMissing('course');

        // Stored text can't follow each reader's time zone, so only the date is given; the activity page shows the exact time.
        $this->courseChanged(
            $activity->course,
            NotificationKind::ActivityPublished,
            "New {$activity->activity_type} in “{$activity->course->title}”: {$activity->title}",
            $activity->due_at ? 'Due '.$activity->due_at->format('j M Y') : null,
        );
    }

    /**
     * A student handed in work: the instructor hears. A later resubmission before grading updates the same note.
     */
    public function submissionReceived(ActivitySubmission $submission): void
    {
        $submission->loadMissing(['user', 'activity.course.instructor']);
        $activity = $submission->activity;
        $instructor = $activity->course->instructor;

        if ($instructor === null || $instructor->is($submission->user)) {
            return;
        }

        $existing = $instructor->unreadNotifications()
            ->where('data->kind', NotificationKind::SubmissionReceived->value)
            ->where('data->submission_id', $submission->getKey())
            ->first();

        $this->sendOrReplace($instructor, new SiteNotification(
            NotificationKind::SubmissionReceived,
            "{$submission->user->name} handed in “{$activity->title}”".($submission->status === SubmissionStatus::Late ? ' (late)' : ''),
            url: $this->path('instructor.courses.activities.submissions', [$activity->course, $activity]),
            extra: ['course_id' => $activity->course_id, 'submission_id' => $submission->getKey()],
        ), $existing);
    }

    public function submissionGraded(ActivitySubmission $submission): void
    {
        $submission->loadMissing(['user', 'activity.course']);
        $activity = $submission->activity;
        $asksAgain = $submission->status === SubmissionStatus::Resubmit;

        $submission->user?->notify(new SiteNotification(
            $asksAgain ? NotificationKind::ResubmissionRequested : NotificationKind::SubmissionGraded,
            $asksAgain
                ? "Please redo “{$activity->title}” in “{$activity->course->title}”"
                : "“{$activity->title}” was graded: {$this->marks($submission->obtained_marks)} / {$this->marks($activity->total_marks)}",
            $submission->feedback ? Str::limit($submission->feedback, self::EXCERPT_LENGTH) : null,
            $this->path('classroom.activities.show', [$activity->course, $activity]),
            ['course_id' => $activity->course_id, 'submission_id' => $submission->getKey()],
        ));
    }

    /**
     * An instructor issued a student's certificate, or marked the course completed and the student had done the work.
     */
    public function certificateIssued(CourseCertificate $certificate): void
    {
        $certificate->loadMissing('user');

        $certificate->user?->notify(new SiteNotification(
            NotificationKind::CertificateIssued,
            "Your certificate for “{$certificate->course_title}” is ready",
            url: $this->path('certificates.show', $certificate),
            extra: ['course_id' => $certificate->course_id, 'certificate_id' => $certificate->getKey()],
        ));
    }

    /**
     * An instructor asked to change the main details of their approved course: the admins hear.
     */
    public function courseChangeRequested(CourseChangeRequest $changeRequest): void
    {
        $changeRequest->loadMissing(['course', 'user']);
        $course = $changeRequest->course;

        foreach ($this->admins([$changeRequest->user_id]) as $admin) {
            $admin->notify(new SiteNotification(
                NotificationKind::CourseChangeRequested,
                ($changeRequest->user?->name ?? 'An instructor')." asked to change the details of “{$course->title}”",
                Str::limit($changeRequest->reason, self::EXCERPT_LENGTH),
                $this->path('admin.course-changes.index'),
                ['course_id' => $course->getKey(), 'change_request_id' => $changeRequest->getKey()],
            ));
        }
    }

    /**
     * An admin applied or turned down a change request: the instructor hears.
     */
    public function courseChangeDecided(CourseChangeRequest $changeRequest): void
    {
        $changeRequest->loadMissing(['course', 'user']);
        $isApproved = $changeRequest->status === ChangeRequestStatus::Approved;

        $changeRequest->user?->notify(new SiteNotification(
            $isApproved ? NotificationKind::CourseChangeApproved : NotificationKind::CourseChangeRejected,
            $isApproved
                ? "Your changes to “{$changeRequest->course->title}” were approved"
                : "Your changes to “{$changeRequest->course->title}” were not approved",
            $changeRequest->review_note ? Str::limit($changeRequest->review_note, self::EXCERPT_LENGTH) : null,
            $this->path('instructor.courses.changes', $changeRequest->course),
            ['course_id' => $changeRequest->course_id, 'change_request_id' => $changeRequest->getKey()],
        ));
    }

    /**
     * A student rated the course: the instructor hears (only for new reviews, not edits).
     */
    public function courseReviewed(CourseReview $review): void
    {
        $review->loadMissing(['user', 'course.instructor']);
        $course = $review->course;

        $course->instructor?->notify(new SiteNotification(
            NotificationKind::CourseReviewed,
            "{$review->user->name} rated “{$course->title}” {$review->rating} out of 5",
            $review->body ? Str::limit($review->body, self::EXCERPT_LENGTH) : null,
            $this->path('courses.show', $course).'#reviews',
            ['course_id' => $course->getKey(), 'review_id' => $review->getKey()],
        ));
    }

    public function reviewReplied(CourseReview $review): void
    {
        $review->loadMissing(['user', 'course']);

        $review->user?->notify(new SiteNotification(
            NotificationKind::ReviewReplied,
            "The instructor replied to your review of “{$review->course->title}”",
            Str::limit((string) $review->instructor_reply, self::EXCERPT_LENGTH),
            $this->path('courses.show', $review->course).'#reviews',
            ['course_id' => $review->course_id, 'review_id' => $review->getKey()],
        ));
    }

    /**
     * A student asked a question in the course's Q&A: the instructor hears.
     */
    public function questionAsked(CourseQuestion $question): void
    {
        $question->loadMissing(['user', 'course.instructor']);
        $course = $question->course;

        if ($course->instructor === null || $course->instructor->is($question->user)) {
            return;
        }

        $course->instructor->notify(new SiteNotification(
            NotificationKind::QuestionAsked,
            "{$question->user->name} asked a question in “{$course->title}”: {$question->title}",
            Str::limit($question->body, self::EXCERPT_LENGTH),
            $this->path('classroom.questions.show', [$course, $question]),
            ['course_id' => $course->getKey(), 'question_id' => $question->getKey()],
        ));
    }

    /**
     * Someone replied to a question: the student who asked hears (unless they replied themselves).
     */
    public function questionAnswered(CourseQuestionReply $reply): void
    {
        $reply->loadMissing(['user', 'question.user', 'question.course']);
        $question = $reply->question;

        if ($question->user === null || $question->user->is($reply->user)) {
            return;
        }

        $question->user->notify(new SiteNotification(
            NotificationKind::QuestionAnswered,
            "{$reply->user->name} replied to your question “{$question->title}”",
            Str::limit($reply->body, self::EXCERPT_LENGTH),
            $this->path('classroom.questions.show', [$question->course, $question]).'#reply-'.$reply->getKey(),
            ['course_id' => $question->course_id, 'question_id' => $question->getKey()],
        ));
    }

    /**
     * Someone with an expired share link asked the post's owner for more time.
     */
    public function shareLinkExtensionRequested(PostShareLink $link): void
    {
        $link->loadMissing('post.user');

        $link->post->user?->notify(new SiteNotification(
            NotificationKind::ShareLinkExtensionRequested,
            "Someone asked for more time to read “{$link->post->title}” ({$link->label()})",
            $link->extension_message,
            $this->path('posts.edit', $link->post).'#share-links',
            ['post_id' => $link->post_id, 'share_link_id' => $link->getKey()],
        ));
    }

    private function marks(mixed $value): string
    {
        $number = (float) $value;

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    /**
     * Active admins, leaving out the given user ids.
     *
     * @param  list<int>  $except
     * @return Collection<int, User>
     */
    private function admins(array $except): Collection
    {
        return User::query()
            ->where('role', UserRole::Admin)
            ->where('is_active', true)
            ->whereKeyNot($except)
            ->get();
    }

    private function unreadAbout(User $user, NotificationKind $kind, Post $post): ?DatabaseNotification
    {
        return $user->unreadNotifications()
            ->where('data->kind', $kind->value)
            ->where('data->post_id', $post->getKey())
            ->first();
    }

    /**
     * Rewrites an unread notification about the same thing (moving it to the top) or sends a new one.
     */
    private function sendOrReplace(User $user, SiteNotification $notification, ?DatabaseNotification $existing): void
    {
        if ($existing === null) {
            $user->notify($notification);

            return;
        }

        $existing->forceFill([
            'data' => $notification->toArray($user),
            'created_at' => now(),
        ])->save();
    }

    /**
     * Site-relative address, so links keep working if the domain changes.
     */
    private function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, absolute: false);
    }
}
