<?php

namespace App\Services\Course;

use App\Enums\Course\ClassSessionStatus;
use App\Models\Course\AcademicTerm;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseTimetableSlot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps an instructor-led course's classes in step with its weekly timetable and its academic term (or, without a
 * term, its start and end dates):
 *
 * - every timetable day in the range gets a class; days a term event blocks (breaks, exams, holidays) get a
 *   cancelled one, so the reason shows on the schedule;
 * - when an event is added or removed later, those classes are cancelled or restored;
 * - timetable classes that no longer fit (a slot removed, the term shortened) are deleted if they are still to
 *   come; past ones stay;
 * - make-up classes, classes the instructor moved and classes they called off themselves are left alone;
 * - when a slot's room or end time changes, its classes (past ones too) follow, unless the instructor set that
 *   class's room or end time by hand.
 */
class ClassScheduler
{
    /**
     * @param  array<string, array{room: string|null, ends_at: string}>  $previousSlots  slotDetails() from before the timetable changed
     * @return array{created: int, cancelled: int, restored: int, removed: int}
     */
    public function sync(Course $course, array $previousSlots = []): array
    {
        $course->load(['academicTerm.events', 'timetableSlots']);
        $counts = ['created' => 0, 'cancelled' => 0, 'restored' => 0, 'removed' => 0];
        $wanted = $this->timetableTimes($course);
        $blockedDays = $course->academicTerm?->blockedDays() ?? [];

        DB::transaction(function () use ($course, $wanted, $blockedDays, $previousSlots, &$counts): void {
            $existing = $course->classSessions()->whereNotNull('timetable_at')->get()
                ->keyBy(fn (CourseClassSession $session): string => $session->timetable_at->format('Y-m-d H:i'));

            foreach ($wanted as $key => $slot) {
                $blockedBy = $blockedDays[$slot['at']->toDateString()] ?? null;
                $session = $existing->pull($key);

                if ($session === null) {
                    $session = new CourseClassSession(['held_on' => $slot['at']->toDateString(), 'starts_at' => $slot['starts_at'], 'ends_at' => $slot['ends_at'], 'room' => $slot['room']]);
                    $session->course()->associate($course);
                    $session->timetable_at = $slot['at'];
                    $this->applyBlock($session, $blockedBy);
                    $session->save();
                    $counts['created']++;

                    continue;
                }

                if ($session->isMoved()) {
                    continue;
                }

                $this->followSlotChanges($session, $slot, $previousSlots[self::slotKey($slot['at'])] ?? null);

                if ($blockedBy !== null && ! $session->isCancelled()) {
                    $this->applyBlock($session, $blockedBy);
                    $session->save();
                    $counts['cancelled']++;
                } elseif ($blockedBy === null && $session->cancelled_by_term) {
                    $session->forceFill(['status' => ClassSessionStatus::Scheduled, 'cancelled_by_term' => false, 'note' => null])->save();
                    $counts['restored']++;
                }
            }

            $this->followSlotChangesOffTimetable($course, $previousSlots);

            $today = CarbonImmutable::today();

            foreach ($existing as $session) {
                if ($session->held_on->gte($today)) {
                    $session->delete();
                    $counts['removed']++;
                }
            }
        });

        return $counts;
    }

    /**
     * Each slot's room and end time, keyed by weekday and start ("2 12:15").
     *
     * @param  Collection<int, CourseTimetableSlot>  $slots
     * @return array<string, array{room: string|null, ends_at: string}>
     */
    public function slotDetails(Collection $slots): array
    {
        return $slots->mapWithKeys(fn (CourseTimetableSlot $slot): array => [
            $slot->weekday.' '.substr((string) $slot->starts_at, 0, 5) => ['room' => $slot->room, 'ends_at' => (string) $slot->ends_at],
        ])->all();
    }

    private static function slotKey(CarbonImmutable $at): string
    {
        return $at->dayOfWeekIso.' '.$at->format('H:i');
    }

    /**
     * Classes not made from the timetable (make-up classes, ones added by an attendance import) on a slot's weekday
     * and start time follow that slot's new room and end time too.
     *
     * @param  array<string, array{room: string|null, ends_at: string}>  $previousSlots
     */
    private function followSlotChangesOffTimetable(Course $course, array $previousSlots): void
    {
        if ($previousSlots === []) {
            return;
        }

        $slots = $this->slotDetails($course->timetableSlots);

        foreach ($course->classSessions()->whereNull('timetable_at')->get() as $session) {
            $key = $session->held_on->dayOfWeekIso.' '.substr((string) $session->starts_at, 0, 5);

            if (isset($slots[$key])) {
                $this->followSlotChanges($session, ['room' => $slots[$key]['room'], 'ends_at' => $slots[$key]['ends_at']], $previousSlots[$key] ?? null);
            }
        }
    }

    /**
     * A class still showing the slot's old room or end time takes the new one; one changed by hand keeps its own.
     *
     * @param  array{room: string|null, ends_at: string}  $slot
     * @param  array{room: string|null, ends_at: string}|null  $previous
     */
    private function followSlotChanges(CourseClassSession $session, array $slot, ?array $previous): void
    {
        if ($previous === null) {
            return;
        }

        if ($session->room === $previous['room'] && $slot['room'] !== $previous['room']) {
            $session->room = $slot['room'];
        }

        if ((string) $session->ends_at === $previous['ends_at'] && $slot['ends_at'] !== $previous['ends_at']) {
            $session->ends_at = $slot['ends_at'];
        }

        if ($session->isDirty()) {
            $session->save();
        }
    }

    /**
     * Re-syncs every course that follows a term, after its dates or events change.
     */
    public function syncTerm(AcademicTerm $term): void
    {
        $term->courses()->each(fn (Course $course) => $this->sync($course));
    }

    /**
     * The classes grouped as on a university plan: "Before the midterm" and "After the midterm" when the term has
     * midterm exams, otherwise one group. Held classes are numbered within their group and overall; cancelled ones
     * have no number.
     *
     * @return list<array{label: string|null, rows: list<array{session: CourseClassSession, number: int|null, overall: int|null}>}>
     */
    public function plan(Course $course): array
    {
        $course->loadMissing('academicTerm.events');
        $midterm = $course->academicTerm?->midtermStartsOn();
        $sessions = $course->classSessions()->with('lecture:id,title')->get();

        $groups = $midterm === null
            ? [[null, $sessions]]
            : [
                ['Before the midterm', $sessions->filter(fn (CourseClassSession $session): bool => $session->held_on->lt($midterm))->values()],
                ['After the midterm', $sessions->filter(fn (CourseClassSession $session): bool => $session->held_on->gte($midterm))->values()],
            ];

        $overall = 0;
        $plan = [];

        foreach ($groups as [$label, $groupSessions]) {
            $number = 0;
            $rows = [];

            foreach ($groupSessions as $session) {
                $held = ! $session->isCancelled();
                $rows[] = [
                    'session' => $session,
                    'number' => $held ? ++$number : null,
                    'overall' => $held ? ++$overall : null,
                ];
            }

            if ($rows !== [] || $label !== null) {
                $plan[] = ['label' => $label, 'rows' => $rows];
            }
        }

        return $plan;
    }

    /**
     * Classes still to come (not cancelled), soonest first.
     *
     * @return Collection<int, CourseClassSession>
     */
    public function upcoming(Course $course, int $limit): Collection
    {
        return $course->classSessions()
            ->with('lecture:id,title')
            ->where('status', ClassSessionStatus::Scheduled)
            ->where('held_on', '>=', CarbonImmutable::today()->toDateString())
            ->limit($limit)
            ->get()
            ->filter(fn (CourseClassSession $session): bool => $session->endDateTime()->isFuture())
            ->values();
    }

    /**
     * The first and last day classes can be on: the term's, or the course's own dates.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function range(Course $course): ?array
    {
        if ($course->academicTerm !== null) {
            return [$course->academicTerm->classes_start_on, $course->academicTerm->classes_end_on];
        }

        if ($course->start_date === null || $course->end_date === null) {
            return null;
        }

        return [CarbonImmutable::parse($course->start_date), CarbonImmutable::parse($course->end_date)];
    }

    /**
     * Every timetable time in the range, keyed "Y-m-d H:i".
     *
     * @return array<string, array{at: CarbonImmutable, starts_at: string, ends_at: string, room: string|null}>
     */
    private function timetableTimes(Course $course): array
    {
        $range = $this->range($course);

        if ($range === null || $course->timetableSlots->isEmpty()) {
            return [];
        }

        [$first, $last] = $range;
        $times = [];

        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            foreach ($course->timetableSlots->where('weekday', $day->dayOfWeekIso) as $slot) {
                $at = CarbonImmutable::parse($day->toDateString().' '.$slot->starts_at);
                $times[$at->format('Y-m-d H:i')] = ['at' => $at, 'starts_at' => (string) $slot->starts_at, 'ends_at' => (string) $slot->ends_at, 'room' => $slot->room];
            }
        }

        return $times;
    }

    private function applyBlock(CourseClassSession $session, ?string $blockedBy): void
    {
        if ($blockedBy === null) {
            return;
        }

        $session->status = ClassSessionStatus::Cancelled;
        $session->cancelled_by_term = true;
        $session->note = mb_substr($blockedBy, 0, CourseClassSession::NOTE_MAX);
    }
}
