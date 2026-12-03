<?php

namespace Database\Seeders;

use App\Models\Course\CourseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The starting course categories. Safe to run more than once, including on the live site (site:deploy runs it):
 * a category is only created when its link is not taken yet, so admins' later renames and order are kept.
 */
class CourseCategorySeeder extends Seeder
{
    /**
     * Broad subject areas, so many courses share each one; the course title and code carry the exact topic
     * (a "Cloud Computing" course sits in "Cloud & Infrastructure").
     *
     * @var list<string>
     */
    public const CATEGORIES = [
        'Programming & Software',
        'Cloud & Infrastructure',
        'Data & AI',
        'Quran & Islamic Studies',
        'Languages',
        'Personal & Professional Skills',
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $position => $name) {
            CourseCategory::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'sort_order' => $position, 'is_active' => true],
            );
        }
    }
}
