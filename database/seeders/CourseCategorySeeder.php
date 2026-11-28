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
     * @var list<string>
     */
    public const CATEGORIES = [
        'Cloud Computing',
        'Object-Oriented Programming',
        'Databases',
        'Arabic Language',
        'Quran Learning',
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
