<?php

namespace App\Models\Course;

use App\Enums\Course\ClassSessionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Course\CourseClassSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One class meeting of an instructor-led course. Classes made from the weekly timetable remember their timetable
 * time (`timetable_at`) even when the instructor moves them; make-up classes have none.
 */
#[Fillable(['course_lecture_id', 'held_on', 'starts_at', 'ends_at', 'room', 'note'])]
class CourseClassSession extends Model
{
    /** @use HasFactory<CourseClassSessionFactory> */
    use HasFactory;

    public const NOTE_MAX = 255;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'timetable_at' => 'immutable_datetime',
            'held_on' => 'immutable_date',
            'status' => ClassSessionStatus::class,
            'cancelled_by_term' => 'boolean',
        ];
    }

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'scheduled',
        'cancelled_by_term' => false,
    ];

    /**
     * Times are kept as "HH:MM:SS" whatever the form sent ("12:15").
     *
     * @return Attribute<string|null, string|null>
     */
    protected function startsAt(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => self::fullTime($value));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function endsAt(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => self::fullTime($value));
    }

    private static function fullTime(?string $value): ?string
    {
        return $value !== null && strlen($value) === 5 ? $value.':00' : $value;
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The lesson (notes, slides) for this class, if the instructor linked one.
     *
     * @return BelongsTo<CourseLecture, $this>
     */
    public function lecture(): BelongsTo
    {
        return $this->belongsTo(CourseLecture::class, 'course_lecture_id');
    }

    /**
     * @return HasMany<ClassAttendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    /**
     * Attendance can be taken from the class's day on, for classes that were not called off.
     */
    public function canTakeAttendance(): bool
    {
        return ! $this->isCancelled() && $this->held_on->lte(CarbonImmutable::today());
    }

    public function isCancelled(): bool
    {
        return $this->status === ClassSessionStatus::Cancelled;
    }

    /**
     * Added by the instructor rather than made from the timetable.
     */
    public function isMakeup(): bool
    {
        return $this->timetable_at === null;
    }

    /**
     * Moved by the instructor away from its timetable time.
     */
    public function isMoved(): bool
    {
        return $this->timetable_at !== null && ! $this->timetable_at->equalTo($this->startDateTime());
    }

    public function startDateTime(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->held_on->toDateString().' '.$this->starts_at);
    }

    public function endDateTime(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->held_on->toDateString().' '.$this->ends_at);
    }

    /**
     * "12:15 – 14:15".
     */
    public function timeLabel(): string
    {
        return substr((string) $this->starts_at, 0, 5).' – '.substr((string) $this->ends_at, 0, 5);
    }
}
