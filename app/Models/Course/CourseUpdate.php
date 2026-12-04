<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "What's new" note an instructor posts about their course (new lessons, fixes, an announcement). Shown on the
 * course page and in the classroom; enrolled students can be notified.
 */
#[Fillable(['title', 'body'])]
class CourseUpdate extends Model
{
    /** @use HasFactory<CourseUpdateFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Who posted it.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
