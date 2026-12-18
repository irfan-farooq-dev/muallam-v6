<?php

namespace App\Policies\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\SubmissionStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseLecture;
use App\Models\User;

/**
 * Who may do what with a course. The instructor manages their own course; admins can manage any.
 * Enrolment and classroom rules come with the enrolment phase.
 */
class CoursePolicy
{
    /**
     * Listed courses are public. Draft, waiting, cancelled and archived ones only show to their instructor and admins.
     */
    public function view(?User $user, Course $course): bool
    {
        return in_array($course->status, CourseStatus::listed(), true) || ($user !== null && $this->manage($user, $course));
    }

    public function manage(User $user, Course $course): bool
    {
        return $course->isTaughtBy($user) || $user->isAdmin();
    }

    /**
     * Editing details. Archived courses are frozen until an admin restores them.
     */
    public function update(User $user, Course $course): bool
    {
        return $this->manage($user, $course) && $course->status !== CourseStatus::Archived;
    }

    /**
     * The main details of an approved course (Course::LOCKED_DETAILS): only admins change them directly.
     */
    public function editLockedDetails(User $user, Course $course): bool
    {
        return $this->update($user, $course) && (! $course->hasLockedDetails() || $user->isAdmin());
    }

    /**
     * The instructor of an approved course asks an admin to change its main details.
     */
    public function requestChanges(User $user, Course $course): bool
    {
        return $course->isTaughtBy($user) && $course->hasLockedDetails() && $course->status !== CourseStatus::Archived;
    }

    /**
     * Copying a course into a new draft (Duplicate course): its instructor, or an admin (the copy keeps the instructor).
     */
    public function duplicate(User $user, Course $course): bool
    {
        return $this->manage($user, $course);
    }

    /**
     * Only the instructor sends their own draft for review.
     */
    public function submit(User $user, Course $course): bool
    {
        return $course->isTaughtBy($user) && $course->status === CourseStatus::Draft;
    }

    /**
     * A lecture's contents (materials, linked post, meeting link): the instructor, admins and approved students;
     * anyone may open a free preview lecture of a listed, open course (meeting links stay for students only).
     */
    public function viewLecture(?User $user, Course $course, CourseLecture $lecture): bool
    {
        if ($user !== null && ($this->manage($user, $course) || $course->isEnrolledBy($user))) {
            return true;
        }

        return $lecture->is_free_preview && $course->isListed() && ! $course->isInviteOnly();
    }

    /**
     * Joining: the course accepts enrolments (before the start, or later when late joining is on), the member doesn't teach it, isn't already in or waiting, and there's a seat.
     */
    public function enroll(User $user, Course $course): bool
    {
        return $course->acceptsEnrollments()
            && ! $course->isTaughtBy($user)
            && ! $course->isEnrolledBy($user)
            && ! $course->hasPendingEnrollment($user)
            && ! $course->isFull();
    }

    /**
     * Paying by card (or with a promo code that makes it free): like joining, but a student whose manual request is
     * still waiting may pay by card instead.
     */
    public function payByCard(User $user, Course $course): bool
    {
        return ! $course->is_free
            && $course->acceptsEnrollments()
            && ! $course->isTaughtBy($user)
            && ! $course->isEnrolledBy($user)
            && ! $course->isFull();
    }

    /**
     * Leaving a course (or withdrawing a request) while it isn't finished.
     */
    public function leave(User $user, Course $course): bool
    {
        return ($course->isEnrolledBy($user) || $course->hasPendingEnrollment($user))
            && in_array($course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true);
    }

    /**
     * The classroom (lectures, materials, meeting links): the instructor, admins and approved students.
     */
    public function accessClassroom(User $user, Course $course): bool
    {
        return $this->manage($user, $course)
            || ($course->isEnrolledBy($user) && in_array($course->status, CourseStatus::listed(), true));
    }

    /**
     * Students see an activity once it is published; the instructor and admins always.
     */
    public function viewActivity(User $user, Course $course, CourseActivity $activity): bool
    {
        return $this->manage($user, $course) || ($activity->is_published && $this->accessClassroom($user, $course));
    }

    /**
     * Handing in work: an approved student, while the course runs, before the due time (or late, if allowed),
     * and not again once graded, unless the instructor asked for it to be redone.
     */
    public function submitActivity(User $user, Course $course, CourseActivity $activity): bool
    {
        if (! $activity->is_published || ! $activity->requires_submission || ! $course->isEnrolledBy($user)
            || ! in_array($course->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true)) {
            return false;
        }

        if ($activity->isPastDue() && ! $activity->allow_late) {
            return false;
        }

        $submission = $activity->submissions()->whereBelongsTo($user)->first();

        return $submission === null || $submission->status !== SubmissionStatus::Graded;
    }

    /**
     * The instructor can delete a course that was never listed and has no students.
     */
    public function delete(User $user, Course $course): bool
    {
        return $course->isTaughtBy($user)
            && in_array($course->status, [CourseStatus::Draft, CourseStatus::PendingReview], true)
            && ! $course->enrollments()->exists();
    }
}
