<?php

namespace App\Services\Course;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Post;
use App\Models\User;

/**
 * A course can link its instructor's private or restricted posts as reading. Approved students of that course may
 * read them without a share link or password (PostPolicy::view asks here). Drafts are never readable this way.
 */
class LinkedPostAccess
{
    public function studentCanRead(User $user, Post $post): bool
    {
        $courseIds = CourseLecture::query()
            ->where('post_id', $post->getKey())
            ->join('course_sections', 'course_sections.id', '=', 'course_lectures.course_section_id')
            ->select('course_sections.course_id')
            ->union(CourseActivity::query()->where('post_id', $post->getKey())->select('course_id'));

        return CourseEnrollment::query()
            ->whereBelongsTo($user)
            ->where('status', EnrollmentStatus::Approved)
            ->whereIn('course_id', $courseIds)
            ->exists();
    }
}
