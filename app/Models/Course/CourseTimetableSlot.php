<?php

namespace App\Models\Course;

use Carbon\CarbonImmutable;
use Database\Factories\Course\CourseTimetableSlotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A weekly class time of a course, e.g. Tuesday 12:15–14:15. Weekdays are ISO numbers: 1 = Monday ... 7 = Sunday.
 */
#[Fillable(['weekday', 'starts_at', 'ends_at', 'room'])]
class CourseTimetableSlot extends Model
{
    /** @use HasFactory<CourseTimetableSlotFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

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

    public function weekdayName(): string
    {
        return CarbonImmutable::now()->startOfWeek()->addDays($this->weekday - 1)->format('l');
    }

    /**
     * "Tuesday (12:15 – 14:15)".
     */
    public function label(): string
    {
        return $this->weekdayName().' ('.substr((string) $this->starts_at, 0, 5).' – '.substr((string) $this->ends_at, 0, 5).')';
    }
}
