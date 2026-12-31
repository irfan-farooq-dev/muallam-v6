<?php

namespace App\Models\Course;

use App\Enums\Course\ChangeRequestStatus;
use App\Enums\Course\CourseDeliveryMode;
use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Models\User;
use App\Services\Course\CourseRoster;
use Database\Factories\Course\CourseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A course taught by one member (the instructor). See docs/courses-module.md.
 */
#[Fillable([
    'course_category_id', 'delivery_mode', 'code', 'title', 'slug', 'summary', 'description', 'thumbnail',
    'is_free', 'fee_amount', 'currency', 'payment_instructions', 'min_students', 'max_students', 'start_date',
    'end_date', 'allows_late_joining', 'join_code', 'pass_mark', 'gives_certificates', 'degree_program', 'batch',
    'semester_number', 'class_section', 'join_email_domain', 'roster_only', 'results_visible',
])]
class Course extends Model
{
    /**
     * Main details an instructor can't change on their own once an admin approved the course; they ask for changes
     * instead (`CourseChangeRequest`). Everything else (dates, limits, syllabus, quizzes, ...) stays editable.
     */
    public const LOCKED_DETAILS = [
        'delivery_mode', 'title', 'code', 'course_category_id', 'summary', 'description', 'thumbnail', 'is_free', 'fee_amount', 'currency',
    ];

    /** @use HasFactory<CourseFactory> */
    use HasFactory;

    /**
     * Creating a course turns on the instructor's Teaching menu.
     */
    protected static function booted(): void
    {
        static::created(function (Course $course): void {
            User::query()->whereKey($course->instructor_id)->where('teaches_courses', false)->update(['teaches_courses' => true]);
        });
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'delivery_mode' => 'instructor_led',
        'pass_mark' => 60,
        'gives_certificates' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
            'delivery_mode' => CourseDeliveryMode::class,
            'is_free' => 'boolean',
            'is_featured' => 'boolean',
            'fee_amount' => 'decimal:2',
            'min_students' => 'integer',
            'max_students' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'allows_late_joining' => 'boolean',
            'pass_mark' => 'integer',
            'gives_certificates' => 'boolean',
            'semester_number' => 'integer',
            'roster_only' => 'boolean',
            'results_visible' => 'boolean',
            'feedback_open' => 'boolean',
            'feedback_roster_only' => 'boolean',
            'rating_average' => 'decimal:2',
            'rating_count' => 'integer',
            'approved_at' => 'datetime',
            'content_updated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'instructor_id');
    }

    /**
     * The university semester the class follows (its calendar of breaks, exams and holidays), if any.
     *
     * @return BelongsTo<AcademicTerm, $this>
     */
    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    /**
     * The class list from the university, by roll number.
     *
     * @return HasMany<CourseRosterEntry, $this>
     */
    public function rosterEntries(): HasMany
    {
        return $this->hasMany(CourseRosterEntry::class)->orderBy('roll_number');
    }

    /**
     * The class details at the top of university sheets (attendance, results).
     *
     * @return array<string, string>
     */
    public function classSheetDetails(): array
    {
        $this->loadMissing('instructor:id,name', 'academicTerm', 'timetableSlots');

        return [
            'Course Name' => $this->title,
            'Course Code' => (string) $this->code,
            'Degree Program' => (string) $this->degree_program,
            'Batch' => (string) $this->batch,
            'Teacher' => (string) $this->instructor?->name,
            'Semester' => trim(($this->semester_number ? 'Semester '.$this->semester_number : '').' '.($this->academicTerm ? '('.$this->academicTerm->name.')' : '')),
            'Section' => (string) $this->class_section,
            'Days' => $this->timetableSlots->map->weekdayName()->unique()->implode(', '),
        ];
    }

    /**
     * The marks scheme of a university class (sessional categories and exams), in order.
     *
     * @return HasMany<CourseAssessment, $this>
     */
    public function assessments(): HasMany
    {
        return $this->hasMany(CourseAssessment::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Why a member can't join this course (the instructor limited joining to university emails or to the roster),
     * or null when they can.
     */
    public function joinBlockedReason(User $user): ?string
    {
        $email = CourseRosterEntry::normalizeEmail($user->email) ?? '';

        if ($this->join_email_domain !== null && ! self::emailIsInDomain($email, $this->join_email_domain)) {
            return "Join with your {$this->join_email_domain} email address: sign in with that account, or change your email in your profile.";
        }

        if ($this->roster_only && app(CourseRoster::class)->entryForEmail($this, $email, $this->rosterEntries()->whereNull('dropped_on')->get()) === null) {
            return 'Only students on the class list can join, and '.$user->email.' is not on it. Ask your instructor to add it.';
        }

        return null;
    }

    /**
     * "ali@pucit.edu.pk" and "ali@student.pucit.edu.pk" are both in "pucit.edu.pk".
     */
    public static function emailIsInDomain(string $email, string $domain): bool
    {
        $emailDomain = mb_strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        $domain = mb_strtolower($domain);

        return $emailDomain === $domain || str_ends_with($emailDomain, '.'.$domain);
    }

    /**
     * Weekly class times, Monday first.
     *
     * @return HasMany<CourseTimetableSlot, $this>
     */
    public function timetableSlots(): HasMany
    {
        return $this->hasMany(CourseTimetableSlot::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /**
     * Class meetings in date order (cancelled ones too).
     *
     * @return HasMany<CourseClassSession, $this>
     */
    public function classSessions(): HasMany
    {
        return $this->hasMany(CourseClassSession::class)->orderBy('held_on')->orderBy('starts_at')->orderBy('id');
    }

    /**
     * The course this one was copied from (Duplicate course), if any.
     *
     * @return BelongsTo<Course, $this>
     */
    public function duplicatedFrom(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'duplicated_from_id');
    }

    /**
     * @return BelongsTo<CourseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CourseCategory::class, 'course_category_id');
    }

    /**
     * The admin who approved it for listing.
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return HasMany<CourseSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasManyThrough<CourseLecture, CourseSection, $this>
     */
    public function lectures(): HasManyThrough
    {
        return $this->hasManyThrough(CourseLecture::class, CourseSection::class);
    }

    /**
     * @return HasMany<CourseEnrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    /**
     * Section quizzes and the final quiz, in order (sections first by their order, the final quiz last).
     *
     * @return HasMany<CourseQuiz, $this>
     */
    public function quizzes(): HasMany
    {
        return $this->hasMany(CourseQuiz::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CoursePromoCode, $this>
     */
    public function promoCodes(): HasMany
    {
        return $this->hasMany(CoursePromoCode::class);
    }

    /**
     * @return HasMany<CoursePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(CoursePayment::class);
    }

    /**
     * The course's Q&A.
     *
     * @return HasMany<CourseQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(CourseQuestion::class);
    }

    /**
     * @return HasMany<CourseReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(CourseReview::class);
    }

    /**
     * Answers to the feedback form.
     *
     * @return HasMany<CourseFeedback, $this>
     */
    public function feedback(): HasMany
    {
        return $this->hasMany(CourseFeedback::class);
    }

    /**
     * "What's new" notes, newest first.
     *
     * @return HasMany<CourseUpdate, $this>
     */
    public function updates(): HasMany
    {
        return $this->hasMany(CourseUpdate::class)->latest()->latest('id');
    }

    /**
     * @return HasMany<CourseCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(CourseCertificate::class);
    }

    /**
     * Students with an approved enrolment.
     *
     * @return BelongsToMany<User, $this>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_enrollments')
            ->wherePivot('status', EnrollmentStatus::Approved->value)
            ->withPivot(['status', 'approved_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<CourseActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(CourseActivity::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Shown in the public course list: approved and not cancelled or archived.
     */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->whereIn('status', CourseStatus::listed());
    }

    public function isEnrolledBy(?User $user): bool
    {
        return $user !== null && $this->enrollmentQueryFor($user)->where('status', EnrollmentStatus::Approved)->exists();
    }

    public function hasPendingEnrollment(?User $user): bool
    {
        return $user !== null && $this->enrollmentQueryFor($user)->where('status', EnrollmentStatus::Pending)->exists();
    }

    /**
     * Open for enrolment: before classes start, or after they started when the instructor allows late joining.
     */
    public function acceptsEnrollments(): bool
    {
        if ($this->isSelfPaced()) {
            return in_array($this->status, [CourseStatus::Enrolling, CourseStatus::InProgress], true);
        }

        return $this->status === CourseStatus::Enrolling
            || ($this->status === CourseStatus::InProgress && $this->allows_late_joining);
    }

    /**
     * Always open: each student starts any time and moves through the lessons at their own speed.
     */
    /**
     * Members marked as dropped on the roster.
     *
     * @return list<int>
     */
    public function droppedUserIds(): array
    {
        return $this->rosterEntries()->whereNotNull('dropped_on')->whereNotNull('user_id')->pluck('user_id')->all();
    }

    public function isSelfPaced(): bool
    {
        return $this->delivery_mode === CourseDeliveryMode::SelfPaced;
    }

    /**
     * Invite-only: left out of the course list, and joining needs the join code (or the join link).
     */
    public function isInviteOnly(): bool
    {
        return $this->join_code !== null;
    }

    /**
     * Compares a code typed by a student, ignoring case and spaces.
     */
    public function joinCodeMatches(?string $code): bool
    {
        if (! $this->isInviteOnly()) {
            return true;
        }

        return hash_equals($this->join_code, Str::upper((string) preg_replace('/\s+/', '', (string) $code)));
    }

    /**
     * The course page with the code filled in, for the instructor to send to their students.
     */
    public function joinUrl(): ?string
    {
        return $this->isInviteOnly() ? route('courses.show', ['course' => $this, 'code' => $this->join_code]) : null;
    }

    /**
     * The university class line, e.g. "BS Information Technology · BSIT 2023-27 · Semester 7 · Morning F23 M OC",
     * or null when no class details are set.
     */
    public function classDetailsLabel(): ?string
    {
        $parts = array_filter([
            $this->degree_program,
            $this->batch,
            $this->semester_number ? 'Semester '.$this->semester_number : null,
            $this->class_section,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * Whether someone may open an invite-only course's page: its instructor, admins, anyone with an enrolment
     * (also a waiting or past one), or someone who came with the join code (remembered for this browser session).
     */
    public function isOpenTo(?User $user, ?string $code = null): bool
    {
        if (! $this->isInviteOnly() || ($user !== null && ($this->isTaughtBy($user) || $user->isAdmin()))) {
            return true;
        }

        if ($user !== null && $this->enrollmentQueryFor($user)->exists()) {
            return true;
        }

        $sessionKey = 'course_access.'.$this->getKey();

        if ($code !== null && $code !== '' && $this->joinCodeMatches($code)) {
            session()->put($sessionKey, $this->join_code);

            return true;
        }

        return session($sessionKey) === $this->join_code;
    }

    /**
     * "Self-paced", "8 Sep 2026 – 15 Jan 2027", "Starts 8 Sep 2026", "Ends 15 Jan 2027" or null.
     */
    public function datesLabel(): ?string
    {
        return match (true) {
            $this->isSelfPaced() => 'Self-paced',
            $this->start_date !== null && $this->end_date !== null => $this->start_date->format('j M Y').' – '.$this->end_date->format('j M Y'),
            $this->start_date !== null => 'Starts '.$this->start_date->format('j M Y'),
            $this->end_date !== null => 'Ends '.$this->end_date->format('j M Y'),
            default => null,
        };
    }

    public function approvedStudentsCount(): int
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Approved)->count();
    }

    /**
     * Enough approved students to start classes.
     */
    public function canStartClasses(): bool
    {
        return $this->approvedStudentsCount() >= max(1, (int) $this->min_students);
    }

    /**
     * No seats left (only when the instructor set a maximum).
     */
    public function isFull(): bool
    {
        return $this->max_students !== null && $this->approvedStudentsCount() >= $this->max_students;
    }

    /**
     * "Free", or the fee with its currency: "PKR 5,000", "USD 19.99".
     */
    public function priceLabel(): string
    {
        if ($this->is_free) {
            return 'Free';
        }

        $amount = (float) $this->fee_amount;

        return $this->currency.' '.number_format($amount, floor($amount) === $amount ? 0 : 2);
    }

    public function isListed(): bool
    {
        return in_array($this->status, CourseStatus::listed(), true);
    }

    public function thumbnailUrl(): ?string
    {
        return $this->thumbnail ? Storage::disk('public')->url($this->thumbnail) : null;
    }

    /**
     * Approved courses keep their main details (see LOCKED_DETAILS) until an admin approves a change.
     */
    public function hasLockedDetails(): bool
    {
        return $this->approved_at !== null && ! in_array($this->status, [CourseStatus::Draft, CourseStatus::PendingReview], true);
    }

    /**
     * @return HasMany<CourseChangeRequest, $this>
     */
    public function changeRequests(): HasMany
    {
        return $this->hasMany(CourseChangeRequest::class)->latest()->latest('id');
    }

    public function pendingChangeRequest(): ?CourseChangeRequest
    {
        return $this->changeRequests()->where('status', ChangeRequestStatus::Pending)->first();
    }

    public function isTaughtBy(?User $user): bool
    {
        return $user !== null && $this->instructor_id === $user->getKey();
    }

    /**
     * @return HasMany<CourseEnrollment, $this>
     */
    private function enrollmentQueryFor(User $user): HasMany
    {
        return $this->enrollments()->whereBelongsTo($user);
    }
}
