<?php

namespace App\Models\Course;

use App\Enums\Course\AcademicEventKind;
use Database\Factories\Course\AcademicTermEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry on a term's calendar: a break, exam week, holiday, deadline... Events that block classes cancel the
 * classes that fall on their days.
 */
#[Fillable(['kind', 'title', 'starts_on', 'ends_on', 'blocks_classes'])]
class AcademicTermEvent extends Model
{
    /** @use HasFactory<AcademicTermEventFactory> */
    use HasFactory;

    public const TITLE_MAX = 200;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AcademicEventKind::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'blocks_classes' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<AcademicTerm, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    /**
     * "Fri 23 Oct 2026" or "23 Oct – 31 Oct 2026".
     */
    public function datesLabel(): string
    {
        if ($this->starts_on->equalTo($this->ends_on)) {
            return $this->starts_on->format('D j M Y');
        }

        return $this->starts_on->format('j M').' – '.$this->ends_on->format('j M Y');
    }
}
