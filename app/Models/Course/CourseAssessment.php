<?php

namespace App\Models\Course;

use App\Enums\Course\AssessmentKind;
use Database\Factories\Course\CourseAssessmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * One part of a university class's marks scheme, worth `weight` of the total (the parts add up to 100). The sessional
 * parts share the sessional total by percentages (see CourseResults::shareSessional()); `weight` keeps the result.
 *
 * - Activities: the course's published activities of `activity_type` (or several: "Lab, Assignment"). Each item counts equally (a 10-mark lab
 *   and a 50-mark lab both count as one lab), or by marks with `weigh_by_marks`; with `count_best` only each student's best
 *   N items count (e.g. best 5 of 7 quizzes).
 * - Online quizzes: the course's published quizzes (Quizzes tab), each student's best submitted attempt; the
 *   same counting and best-N rule as activities.
 * - Exam: marks entered per roster student "out of" `out_of`, scaled to the weight; `breakdown` lists its CLOs
 *   and what each is out of, when the marks are kept per CLO.
 */
#[Fillable(['name', 'weight', 'activity_type', 'weigh_by_marks', 'count_best', 'out_of', 'held_on', 'sort_order'])]
class CourseAssessment extends Model
{
    /** @use HasFactory<CourseAssessmentFactory> */
    use HasFactory;

    public const NAME_MAX = 50;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssessmentKind::class,
            'weight' => 'decimal:2',
            'weigh_by_marks' => 'boolean',
            'count_best' => 'integer',
            'out_of' => 'decimal:2',
            'held_on' => 'immutable_date',
            'breakdown' => 'array',
            'marks_hidden' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * @return HasMany<CourseExamMark, $this>
     */
    public function examMarks(): HasMany
    {
        return $this->hasMany(CourseExamMark::class);
    }

    public function isExam(): bool
    {
        return $this->kind === AssessmentKind::Exam;
    }

    public function isSessional(): bool
    {
        return $this->kind->isSessional();
    }

    /**
     * The activity types this category counts, in lower case. A type is matched as typed first, so one that has a
     * comma in its own name still works.
     *
     * @return list<string>
     */
    public function activityTypes(): array
    {
        $typed = mb_strtolower(Str::squish((string) $this->activity_type));

        return collect([$typed, ...explode(',', $typed)])->map(fn (string $type): string => trim($type))->filter()->unique()->values()->all();
    }

    /**
     * "Assignment · each counts equally · best 5 count", "marks out of 50, scaled to 35 · held on 12 Nov 2026".
     */
    public function ruleLabel(): string
    {
        if ($this->isExam()) {
            return 'marks out of '.self::number((float) $this->out_of).', scaled to '.self::number((float) $this->weight)
                .($this->held_on === null ? '' : ' · held on '.$this->held_on->format('j M Y'));
        }

        return implode(' · ', array_filter([
            $this->kind === AssessmentKind::OnlineQuizzes ? 'online quizzes (best attempt)' : 'activities of type “'.implode('” or “', array_map(trim(...), explode(',', (string) $this->activity_type))).'”',
            $this->weigh_by_marks ? 'counted by marks' : 'each counts equally',
            $this->count_best ? 'best '.$this->count_best.' count' : null,
        ]));
    }

    /**
     * 25, 12.5.
     */
    public static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
