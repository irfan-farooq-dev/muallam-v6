<?php

namespace App\Services\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseCertificate;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\QuizAttempt;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * When a student has finished a course, and their certificate.
 *
 * - Self-paced: finished automatically once every lesson is marked as done and every published required quiz is passed.
 * - Instructor-led: lessons are taught live, so only the required quizzes count. Students who passed them finish when
 *   the instructor marks the course as completed (or, after that, as soon as they pass). The instructor can also mark
 *   any student as finished, or withdraw a certificate, from the Students page.
 *
 * Finishing sets `course_enrollments.completed_at` and, when the course gives certificates, issues one. A withdrawn
 * certificate is never re-issued automatically; only the instructor can issue it again.
 */
class CourseCompletion
{
    public function __construct(private readonly CourseProgress $progress, private readonly Notifier $notifier) {}

    /**
     * What one student has done towards finishing.
     *
     * @return array{counts_lessons: bool, lessons_done: int, lessons_total: int, quizzes_passed: int, quizzes_required: int, met: bool}
     */
    public function requirements(CourseEnrollment $enrollment): array
    {
        return $this->requirementsFor($enrollment->course, collect([$enrollment]))[$enrollment->getKey()];
    }

    /**
     * The same for many students of one course, in a few queries (the instructor's Students page).
     *
     * @param  Collection<int, CourseEnrollment>  $enrollments
     * @return array<int, array{counts_lessons: bool, lessons_done: int, lessons_total: int, quizzes_passed: int, quizzes_required: int, met: bool}>
     */
    public function requirementsFor(Course $course, Collection $enrollments): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $countsLessons = $course->isSelfPaced();
        $lessons = $countsLessons ? $this->progress->forEnrollments($enrollments) : [];
        $requiredQuizIds = $course->quizzes()->where('is_published', true)->where('is_required', true)->pluck('id');

        $passed = $requiredQuizIds->isEmpty() ? collect() : QuizAttempt::query()
            ->whereIn('course_enrollment_id', $enrollments->map->getKey()->all())
            ->whereIn('course_quiz_id', $requiredQuizIds)
            ->where('passed', true)
            ->groupBy('course_enrollment_id')
            ->pluck(DB::raw('count(distinct course_quiz_id)'), 'course_enrollment_id');

        return $enrollments->mapWithKeys(function (CourseEnrollment $enrollment) use ($countsLessons, $lessons, $requiredQuizIds, $passed): array {
            $done = $lessons[$enrollment->getKey()]['done'] ?? 0;
            $total = $lessons[$enrollment->getKey()]['total'] ?? 0;
            $quizzesPassed = (int) ($passed[$enrollment->getKey()] ?? 0);
            $quizzesMet = $quizzesPassed >= $requiredQuizIds->count();

            // A self-paced course needs something to finish: at least one lesson or one required quiz.
            $met = $countsLessons
                ? $done >= $total && $quizzesMet && ($total + $requiredQuizIds->count()) > 0
                : $quizzesMet;

            return [$enrollment->getKey() => [
                'counts_lessons' => $countsLessons,
                'lessons_done' => $done,
                'lessons_total' => $total,
                'quizzes_passed' => $quizzesPassed,
                'quizzes_required' => $requiredQuizIds->count(),
                'met' => $met,
            ]];
        })->all();
    }

    /**
     * Called after a student marks a lesson as done or submits a quiz: finishes the course for them when they've done
     * everything and finishing is automatic for this course. Returns whether they finished just now.
     */
    public function refresh(CourseEnrollment $enrollment): bool
    {
        $course = $enrollment->course;
        $isAutomatic = $course->isSelfPaced() || $course->status === CourseStatus::Completed;

        if (! $isAutomatic || ! $this->canFinishAutomatically($enrollment) || ! $this->requirements($enrollment)['met']) {
            return false;
        }

        $this->complete($enrollment);

        return true;
    }

    /**
     * The instructor marked an instructor-led course as completed: everyone who passed the required quizzes finishes.
     * Returns how many students finished now.
     */
    public function completeCourse(Course $course, User $instructor): int
    {
        $enrollments = $course->enrollments()
            ->where('status', EnrollmentStatus::Approved)
            ->whereNull('completed_at')
            ->whereDoesntHave('certificate')
            ->get()
            ->each->setRelation('course', $course);

        $requirements = $this->requirementsFor($course, $enrollments);

        return $enrollments
            ->filter(fn (CourseEnrollment $enrollment): bool => $requirements[$enrollment->getKey()]['met'])
            ->each(fn (CourseEnrollment $enrollment) => $this->complete($enrollment, $instructor))
            ->count();
    }

    /**
     * Marks the student as finished and, if the course gives certificates, issues (or restores) theirs. Safe to call
     * twice. When someone other than the student did it, the student is told.
     */
    public function complete(CourseEnrollment $enrollment, ?User $issuedBy = null): ?CourseCertificate
    {
        $course = $enrollment->course;

        $certificate = DB::transaction(function () use ($enrollment, $course, $issuedBy): ?CourseCertificate {
            $locked = CourseEnrollment::whereKey($enrollment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->completed_at === null) {
                $locked->forceFill(['completed_at' => now()])->save();
                $enrollment->completed_at = $locked->completed_at;
            }

            if (! $course->gives_certificates) {
                return null;
            }

            $certificate = $locked->certificate()->first();

            if ($certificate !== null && ! $certificate->isRevoked()) {
                return null;
            }

            $certificate ??= new CourseCertificate;
            $certificate->forceFill([
                'code' => $certificate->code ?? CourseCertificate::newCode(),
                'course_enrollment_id' => $locked->getKey(),
                'course_id' => $course->getKey(),
                'user_id' => $locked->user_id,
                'student_name' => $locked->user->name,
                'course_title' => $course->title,
                'instructor_name' => $course->instructor?->name,
                'delivery_mode' => $course->delivery_mode,
                'issued_at' => now(),
                'issued_by' => $issuedBy?->getKey(),
                'revoked_at' => null,
                'revoked_reason' => null,
            ])->save();

            return $certificate;
        });

        $enrollment->unsetRelation('certificate');

        if ($certificate !== null && $issuedBy !== null && $issuedBy->getKey() !== $enrollment->user_id) {
            $this->notifier->certificateIssued($certificate);
        }

        return $certificate;
    }

    /**
     * The instructor takes a student's completion back: the certificate stops being valid (the check page says so)
     * and the student is no longer shown as finished. It is not re-issued automatically.
     */
    public function withdraw(CourseEnrollment $enrollment, ?string $reason): void
    {
        DB::transaction(function () use ($enrollment, $reason): void {
            $enrollment->forceFill(['completed_at' => null])->save();
            $enrollment->certificate()->whereNull('revoked_at')->update([
                'revoked_at' => now(),
                'revoked_reason' => $reason,
                'updated_at' => now(),
            ]);
        });

        $enrollment->unsetRelation('certificate');
    }

    private function canFinishAutomatically(CourseEnrollment $enrollment): bool
    {
        if ($enrollment->status !== EnrollmentStatus::Approved || $enrollment->completed_at !== null) {
            return false;
        }

        return ! $enrollment->certificate()->exists();
    }
}
