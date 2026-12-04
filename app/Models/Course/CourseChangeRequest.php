<?php

namespace App\Models\Course;

use App\Enums\Course\ChangeRequestStatus;
use App\Models\User;
use Database\Factories\Course\CourseChangeRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An instructor's request to change the main details of an approved course (see `Course::LOCKED_DETAILS`).
 * `changes` holds only the fields that change, with their new values; `previous` the values they had when asked.
 * A new cover image is stored straight away and its path kept in `changes.thumbnail` until the request is decided.
 * Nothing is mass assignable: requests are made and decided by `App\Services\Course\CourseChangeRequests`.
 */
class CourseChangeRequest extends Model
{
    /** @use HasFactory<CourseChangeRequestFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'previous' => 'array',
            'status' => ChangeRequestStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === ChangeRequestStatus::Pending;
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * The instructor who asked.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
