<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseQuestionReplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An answer or comment on a course question, by the instructor, an admin or another student.
 */
#[Fillable(['body'])]
class CourseQuestionReply extends Model
{
    /** @use HasFactory<CourseQuestionReplyFactory> */
    use HasFactory;

    public const BODY_MAX = 5000;

    /**
     * @return BelongsTo<CourseQuestion, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(CourseQuestion::class, 'course_question_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
