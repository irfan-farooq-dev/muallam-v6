<?php

namespace App\Models\Course;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\User;
use App\Services\Course\CourseRoster;
use Database\Factories\Course\CourseEnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A student's place in a course. One per student per course.
 */
#[Fillable(['payment_reference', 'note'])]
#[Hidden(['payment_proof_path'])]
class CourseEnrollment extends Model
{
    /** @use HasFactory<CourseEnrollmentFactory> */
    use HasFactory;

    /**
     * A student joining a university class is linked to their row on the class roster (see CourseRoster).
     */
    protected static function booted(): void
    {
        static::saved(function (CourseEnrollment $enrollment): void {
            if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged('status')) {
                app(CourseRoster::class)->linkEnrollment($enrollment);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'fee_paid' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'approved_at' => 'datetime',
            'last_studied_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Lessons this student marked as done.
     *
     * @return HasMany<LectureProgress, $this>
     */
    public function progress(): HasMany
    {
        return $this->hasMany(LectureProgress::class);
    }

    /**
     * @return HasMany<QuizAttempt, $this>
     */
    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /**
     * @return HasOne<CourseCertificate, $this>
     */
    public function certificate(): HasOne
    {
        return $this->hasOne(CourseCertificate::class);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * The promo code a manual (bank transfer) request used.
     *
     * @return BelongsTo<CoursePromoCode, $this>
     */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(CoursePromoCode::class, 'course_promo_code_id');
    }

    /**
     * The lesson the student opened last, for "Continue where you left off".
     *
     * @return BelongsTo<CourseLecture, $this>
     */
    public function lastLecture(): BelongsTo
    {
        return $this->belongsTo(CourseLecture::class, 'last_lecture_id');
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The student.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The instructor or admin who approved it.
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * The student completed the course, or an instructor-led course is over. A closed self-paced course ("completed"
     * status) stays current for its students until they finish it.
     */
    public function isFinished(): bool
    {
        return $this->status === EnrollmentStatus::Approved
            && ($this->isCompleted() || (! $this->course->isSelfPaced() && $this->course->status === CourseStatus::Completed));
    }

    /**
     * Enrolled in a course that is open or running (not cancelled or archived).
     */
    public function isCurrent(): bool
    {
        return $this->status === EnrollmentStatus::Approved && ! $this->isFinished() && $this->course->isListed();
    }
}
