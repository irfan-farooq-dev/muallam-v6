<?php

namespace App\Http\Controllers\Course;

use App\Enums\Course\MaterialKind;
use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\Course\CourseLecture;
use App\Models\Course\LectureMaterial;
use App\Services\Course\CourseFiles;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a private lecture file for those allowed to open the lecture (CoursePolicy::viewLecture).
 * Others get "not found", so private files don't reveal that they exist.
 */
class MaterialDownloadController extends Controller
{
    public function __invoke(Course $course, CourseLecture $lecture, LectureMaterial $material): StreamedResponse
    {
        abort_unless(Gate::allows('viewLecture', [$course, $lecture]), 404);
        abort_unless($material->kind === MaterialKind::File && $material->file_path, 404);
        abort_unless(Storage::disk(CourseFiles::DISK)->exists($material->file_path), 404);

        return Storage::disk(CourseFiles::DISK)->download($material->file_path, $material->original_name ?? 'file', [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
