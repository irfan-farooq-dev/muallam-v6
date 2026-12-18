<?php

namespace App\Models\Course;

use App\Enums\Course\AcademicEventKind;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\Course\AcademicTermFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A university semester (e.g. "PU FCIT Fall 2026"), entered by an instructor from the university's calendar:
 * when classes run, plus breaks, exam weeks, holidays and deadlines. The instructor reuses it for all their courses
 * that semester, and may share it so other instructors can pick it too (only the owner and admins change it).
 * Courses that use it get their classes generated from their weekly timetable, skipping the days its events block.
 * No admin approval: like a course's dates, it is scheduling the instructor manages.
 */
#[Fillable(['name', 'institution', 'classes_start_on', 'classes_end_on', 'is_shared'])]
class AcademicTerm extends Model
{
    /** @use HasFactory<AcademicTermFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'classes_start_on' => 'immutable_date',
            'classes_end_on' => 'immutable_date',
            'is_shared' => 'boolean',
        ];
    }

    /**
     * The instructor who entered it (null for terms entered by a since-deleted member).
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->getKey();
    }

    /**
     * Terms a member can pick for a course: their own and shared ones (admins: all).
     */
    #[Scope]
    protected function availableTo(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            // A condition that is always true, so callers can safely add `orWhere(...)` after it.
            $query->whereNotNull($query->qualifyColumn('id'));

            return;
        }

        $query->where(fn (Builder $available) => $available->whereBelongsTo($user, 'owner')->orWhere('is_shared', true));
    }

    /**
     * @return HasMany<AcademicTermEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(AcademicTermEvent::class)->orderBy('starts_on')->orderBy('id');
    }

    /**
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * The first day of the midterm exams, which splits classes into "before the midterm" and "after".
     */
    public function midtermStartsOn(): ?CarbonInterface
    {
        return $this->events->firstWhere('kind', AcademicEventKind::MidtermExams)?->starts_on;
    }

    /**
     * Days without classes: "Y-m-d" => the event's title.
     *
     * @return array<string, string>
     */
    public function blockedDays(): array
    {
        $days = [];

        foreach ($this->events->where('blocks_classes', true) as $event) {
            for ($day = $event->starts_on; $day->lte($event->ends_on); $day = $day->addDay()) {
                $days[$day->toDateString()] ??= $event->title;
            }
        }

        return $days;
    }

    /**
     * "7 Sep 2026 – 1 Jan 2027".
     */
    public function datesLabel(): string
    {
        return $this->classes_start_on->format('j M Y').' – '.$this->classes_end_on->format('j M Y');
    }
}
