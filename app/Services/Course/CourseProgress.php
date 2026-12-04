<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\LectureProgress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's way through a course: lessons marked as done, the percentage, and where to pick up again.
 * Deleting a lecture deletes its progress rows (cascade), so counts always match the current syllabus;
 * lessons added later simply count as not done yet.
 */
class CourseProgress
{
    /**
     * @return array{done: int, total: int, percent: int}
     */
    public function summary(CourseEnrollment $enrollment): array
    {
        return $this->forEnrollments(collect([$enrollment]))[$enrollment->getKey()];
    }

    /**
     * Progress of many enrolments in two queries (My learning, the instructor's Students page).
     *
     * @param  Collection<int, CourseEnrollment>  $enrollments
     * @return array<int, array{done: int, total: int, percent: int}>
     */
    public function forEnrollments(Collection $enrollments): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $totals = CourseLecture::query()
            ->join('course_sections', 'course_sections.id', '=', 'course_lectures.course_section_id')
            ->whereIn('course_sections.course_id', $enrollments->pluck('course_id')->unique())
            ->groupBy('course_sections.course_id')
            ->pluck(DB::raw('count(*)'), 'course_sections.course_id');

        $done = LectureProgress::query()
            ->whereIn('course_enrollment_id', $enrollments->map->getKey()->all())
            ->groupBy('course_enrollment_id')
            ->pluck(DB::raw('count(*)'), 'course_enrollment_id');

        return $enrollments->mapWithKeys(function (CourseEnrollment $enrollment) use ($totals, $done): array {
            $total = (int) ($totals[$enrollment->course_id] ?? 0);
            $completed = min($total, (int) ($done[$enrollment->getKey()] ?? 0));

            return [$enrollment->getKey() => [
                'done' => $completed,
                'total' => $total,
                'percent' => $total === 0 ? 0 : (int) floor($completed * 100 / $total),
            ]];
        })->all();
    }

    /**
     * IDs of the lessons this student has finished.
     *
     * @return Collection<int, int>
     */
    public function completedLectureIds(CourseEnrollment $enrollment): Collection
    {
        return $enrollment->progress()->pluck('course_lecture_id');
    }

    public function markComplete(CourseEnrollment $enrollment, CourseLecture $lecture): void
    {
        $enrollment->progress()->firstOrCreate(
            ['course_lecture_id' => $lecture->getKey()],
            ['completed_at' => now()],
        );
    }

    public function markIncomplete(CourseEnrollment $enrollment, CourseLecture $lecture): void
    {
        $enrollment->progress()->where('course_lecture_id', $lecture->getKey())->delete();
    }

    /**
     * Remembers the lesson a student opened, for "Continue where you left off".
     */
    public function recordVisit(CourseEnrollment $enrollment, CourseLecture $lecture): void
    {
        $enrollment->forceFill(['last_lecture_id' => $lecture->getKey(), 'last_studied_at' => now()])->saveQuietly();
    }

    /**
     * Where a returning student continues: the lesson they opened last, else their first unfinished one, else the first.
     *
     * @param  Collection<int, CourseLecture>  $lectures  The course's lectures in syllabus order.
     */
    public function resumeLecture(CourseEnrollment $enrollment, Collection $lectures): ?CourseLecture
    {
        $last = $lectures->firstWhere('id', $enrollment->last_lecture_id);

        if ($last !== null) {
            return $last;
        }

        $done = $this->completedLectureIds($enrollment);

        return $lectures->first(fn (CourseLecture $lecture): bool => ! $done->contains($lecture->getKey())) ?? $lectures->first();
    }

    /**
     * The course's lectures in syllabus order (sections, then lectures).
     *
     * @return Collection<int, CourseLecture>
     */
    public function lecturesInOrder(Course $course): Collection
    {
        return $course->loadMissing('sections.lectures')->sections->flatMap->lectures->values();
    }
}
