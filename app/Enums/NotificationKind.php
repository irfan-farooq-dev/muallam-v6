<?php

namespace App\Enums;

/**
 * What a notification is about. Stored in the notification's data as "kind".
 */
enum NotificationKind: string
{
    case PostLiked = 'post_liked';
    case PostCommented = 'post_commented';
    case CommentReplied = 'comment_replied';
    case PostEditedByAdmin = 'post_edited_by_admin';
    case PostUnpublishedByAdmin = 'post_unpublished_by_admin';
    case PostDeletedByAdmin = 'post_deleted_by_admin';
    case CommentHiddenByAdmin = 'comment_hidden_by_admin';
    case CommentDeletedByAdmin = 'comment_deleted_by_admin';
    case MemberRegistered = 'member_registered';
    case PostPublished = 'post_published';
    case NewComment = 'new_comment';
    case ContactMessage = 'contact_message';
    case CourseSubmitted = 'course_submitted';
    case CourseApproved = 'course_approved';
    case CourseReturned = 'course_returned';
    case CourseCategorySuggested = 'course_category_suggested';
    case CourseCategoryApproved = 'course_category_approved';
    case StudentEnrolled = 'student_enrolled';
    case EnrollmentRequested = 'enrollment_requested';
    case EnrollmentApproved = 'enrollment_approved';
    case EnrollmentRejected = 'enrollment_rejected';
    case CourseStarted = 'course_started';
    case CourseCancelled = 'course_cancelled';
    case CourseRescheduled = 'course_rescheduled';
    case ActivityPublished = 'activity_published';
    case SubmissionReceived = 'submission_received';
    case SubmissionGraded = 'submission_graded';
    case ResubmissionRequested = 'resubmission_requested';
    case ShareLinkExtensionRequested = 'share_link_extension_requested';
    case CertificateIssued = 'certificate_issued';
    case CourseUpdatePosted = 'course_update_posted';
    case CourseChangeRequested = 'course_change_requested';
    case CourseChangeApproved = 'course_change_approved';
    case CourseChangeRejected = 'course_change_rejected';
    case CourseReviewed = 'course_reviewed';
    case ReviewReplied = 'review_replied';
    case QuestionAsked = 'question_asked';
    case QuestionAnswered = 'question_answered';
    case FeedbackRequested = 'feedback_requested';

    /**
     * Bootstrap Icons name (public site); the admin panel maps it to Boxicons.
     */
    public function icon(): string
    {
        return match ($this) {
            self::PostLiked => 'bi-hand-thumbs-up',
            self::PostCommented, self::NewComment => 'bi-chat',
            self::CommentReplied => 'bi-reply',
            self::PostEditedByAdmin => 'bi-pencil-square',
            self::PostUnpublishedByAdmin => 'bi-eye-slash',
            self::PostDeletedByAdmin, self::CommentDeletedByAdmin => 'bi-trash',
            self::CommentHiddenByAdmin => 'bi-chat-square-dots',
            self::MemberRegistered => 'bi-person-plus',
            self::PostPublished => 'bi-journal-check',
            self::ContactMessage => 'bi-envelope',
            self::CourseSubmitted => 'bi-mortarboard',
            self::CourseApproved => 'bi-patch-check',
            self::CourseReturned => 'bi-arrow-return-left',
            self::CourseCategorySuggested, self::CourseCategoryApproved => 'bi-bookmark-plus',
            self::StudentEnrolled, self::EnrollmentRequested => 'bi-person-plus',
            self::EnrollmentApproved => 'bi-mortarboard',
            self::EnrollmentRejected => 'bi-person-x',
            self::CourseStarted => 'bi-play-circle',
            self::CourseCancelled => 'bi-x-circle',
            self::CourseRescheduled => 'bi-calendar-event',
            self::ActivityPublished => 'bi-clipboard-check',
            self::SubmissionReceived => 'bi-inbox',
            self::SubmissionGraded => 'bi-award',
            self::ResubmissionRequested => 'bi-arrow-repeat',
            self::ShareLinkExtensionRequested => 'bi-hourglass-split',
            self::CertificateIssued => 'bi-patch-check-fill',
            self::CourseUpdatePosted => 'bi-megaphone',
            self::CourseChangeRequested => 'bi-pencil-square',
            self::CourseChangeApproved => 'bi-check2-circle',
            self::CourseChangeRejected => 'bi-x-octagon',
            self::CourseReviewed => 'bi-star',
            self::ReviewReplied => 'bi-reply',
            self::QuestionAsked => 'bi-question-circle',
            self::QuestionAnswered => 'bi-chat-left-text',
            self::FeedbackRequested => 'bi-chat-heart',
        };
    }

    public function adminIcon(): string
    {
        return match ($this) {
            self::PostLiked => 'bx-like',
            self::PostCommented, self::NewComment => 'bx-comment',
            self::CommentReplied => 'bx-reply',
            self::PostEditedByAdmin => 'bx-edit',
            self::PostUnpublishedByAdmin => 'bx-hide',
            self::PostDeletedByAdmin, self::CommentDeletedByAdmin => 'bx-trash',
            self::CommentHiddenByAdmin => 'bx-comment-x',
            self::MemberRegistered => 'bx-user-plus',
            self::PostPublished => 'bx-news',
            self::ContactMessage => 'bx-envelope',
            self::CourseSubmitted => 'bx-book-open',
            self::CourseApproved => 'bx-badge-check',
            self::CourseReturned => 'bx-undo',
            self::CourseCategorySuggested, self::CourseCategoryApproved => 'bx-bookmark-plus',
            self::StudentEnrolled, self::EnrollmentRequested => 'bx-user-plus',
            self::EnrollmentApproved => 'bx-book-reader',
            self::EnrollmentRejected => 'bx-user-x',
            self::CourseStarted => 'bx-play-circle',
            self::CourseCancelled => 'bx-x-circle',
            self::CourseRescheduled => 'bx-calendar-event',
            self::ActivityPublished => 'bx-task',
            self::SubmissionReceived => 'bx-inbox',
            self::SubmissionGraded => 'bx-medal',
            self::ResubmissionRequested => 'bx-revision',
            self::ShareLinkExtensionRequested => 'bx-time-five',
            self::CertificateIssued => 'bx-certification',
            self::CourseUpdatePosted => 'bx-bell',
            self::CourseChangeRequested => 'bx-edit-alt',
            self::CourseChangeApproved => 'bx-check-circle',
            self::CourseChangeRejected => 'bx-x-circle',
            self::CourseReviewed => 'bx-star',
            self::ReviewReplied => 'bx-reply',
            self::QuestionAsked => 'bx-help-circle',
            self::QuestionAnswered => 'bx-message-detail',
            self::FeedbackRequested => 'bx-comment-detail',
        };
    }
}
