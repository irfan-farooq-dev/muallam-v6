<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseSection;
use App\Services\Course\CourseFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Downloads all lecture files of one section as a zip, for those who can open the classroom.
 */
class SectionDownloadController extends Controller
{
    public function __invoke(Course $course, CourseSection $section, CourseFiles $files): BinaryFileResponse
    {
        Gate::authorize('accessClassroom', $course);

        return $files->downloadZip(
            $section->load('lectures.materials')->files()->map->only(['file_path', 'original_name']),
            "{$course->title} - {$section->title}.zip",
        );
    }
}
