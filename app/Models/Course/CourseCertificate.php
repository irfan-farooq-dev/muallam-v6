<?php

namespace App\Models\Course;

use App\Enums\Course\CourseDeliveryMode;
use App\Models\User;
use Database\Factories\Course\CourseCertificateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A certificate for finishing a course. The names and title are copied when it is issued, so the public check page
 * (`/certificates/{code}`) keeps working if the course, the student or the instructor is later renamed or deleted.
 * Nothing is mass assignable: certificates are only made by `App\Services\Course\CourseCompletion`.
 */
class CourseCertificate extends Model
{
    /** @use HasFactory<CourseCertificateFactory> */
    use HasFactory;

    /**
     * Letters and digits that can't be mistaken for each other (no 0/O, 1/I/L).
     */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const CODE_GROUPS = 3;

    private const CODE_GROUP_LENGTH = 4;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_mode' => CourseDeliveryMode::class,
            'issued_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * A new random code such as "K7QM-4XPA-R2TB".
     */
    public static function newCode(): string
    {
        do {
            $groups = [];

            for ($group = 0; $group < self::CODE_GROUPS; $group++) {
                $groups[] = collect(range(1, self::CODE_GROUP_LENGTH))
                    ->map(fn (): string => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])
                    ->implode('');
            }

            $code = implode('-', $groups);
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /**
     * Puts a typed code into the stored form: upper case, dashes between the groups, spaces and stray marks dropped.
     */
    public static function normalizeCode(string $code): string
    {
        $plain = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return implode('-', str_split($plain, self::CODE_GROUP_LENGTH));
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * @return BelongsTo<CourseEnrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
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
     * The instructor or admin who issued it; null when it was issued automatically.
     *
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
