<?php

namespace App\Services\Course;

use App\Models\User;
use App\Services\ImageProcessor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores a course's cover image as a WebP at most 1200px wide, on the public disk (it is shown on course cards).
 */
class CourseThumbnailProcessor
{
    public const MAX_WIDTH = 1200;

    public function __construct(private ImageProcessor $images) {}

    public function store(User $instructor, UploadedFile $file): string
    {
        $image = $this->images->limitWidth($this->images->load($file), self::MAX_WIDTH);

        $path = "courses/{$instructor->getKey()}/covers/".Str::uuid().'.webp';
        Storage::disk('public')->put($path, $this->images->toWebp($image));

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }
}
