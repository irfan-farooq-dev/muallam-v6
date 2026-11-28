<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use Illuminate\Support\Str;

/**
 * Unique course links: "intro-to-databases", then "intro-to-databases-2", ... Set once when a course is created.
 */
class CourseSlugGenerator
{
    private const MAX_BASE_LENGTH = 200;

    /**
     * Words used by other /courses/... addresses.
     */
    private const RESERVED = ['create', 'mine'];

    public function generate(string $title): string
    {
        $base = Str::of($title)->slug()->limit(self::MAX_BASE_LENGTH, '')->trim('-')->toString() ?: 'course';

        $taken = Course::query()
            ->where(fn ($query) => $query->where('slug', $base)->orWhere('slug', 'like', $base.'-%'))
            ->pluck('slug')
            ->flip();

        if (! $taken->has($base) && ! in_array($base, self::RESERVED, true)) {
            return $base;
        }

        $suffix = 2;

        while ($taken->has("{$base}-{$suffix}")) {
            $suffix++;
        }

        return "{$base}-{$suffix}";
    }
}
