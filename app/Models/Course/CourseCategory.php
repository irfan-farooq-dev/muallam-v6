<?php

namespace App\Models\Course;

use App\Models\User;
use Database\Factories\Course\CourseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A course subject (separate from blog categories). A member's suggestion stays inactive until an admin approves it.
 */
#[Fillable(['name', 'slug', 'description', 'sort_order', 'is_active', 'suggested_by'])]
class CourseCategory extends Model
{
    /** @use HasFactory<CourseCategoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<Course, $this>
     */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /**
     * The member who suggested it (null for categories added by admins).
     *
     * @return BelongsTo<User, $this>
     */
    public function suggestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'suggested_by');
    }

    public function isSuggestion(): bool
    {
        return ! $this->is_active && $this->suggested_by !== null;
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Waiting for an admin: suggested by a member and not approved yet.
     */
    #[Scope]
    protected function suggested(Builder $query): void
    {
        $query->where('is_active', false)->whereNotNull('suggested_by');
    }
}
