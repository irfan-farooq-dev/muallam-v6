<?php

namespace App\Services\Course;

use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\LectureMaterial;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Course files on the private "local" disk (storage/app/private): lecture materials now, activity attachments,
 * payment proofs and submissions later. They are never public; MaterialDownloadController streams them after a
 * permission check. The database deletes rows by cascade, so callers collect file paths first and delete them here.
 */
class CourseFiles
{
    public const DISK = 'local';

    /**
     * @return array{file_path: string, original_name: string, mime_type: string|null, file_size: int}
     */
    public function storeMaterial(Course $course, UploadedFile $file): array
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $path = $file->storeAs("courses/{$course->getKey()}/materials", Str::uuid().'.'.$extension, self::DISK);

        return [
            'file_path' => $path,
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => (int) $file->getSize(),
        ];
    }

    /**
     * A student's receipt for a paid course, seen only by the instructor and admins.
     */
    public function storePaymentProof(Course $course, UploadedFile $file): string
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');

        return $file->storeAs("courses/{$course->getKey()}/payments", Str::uuid().'.'.$extension, self::DISK);
    }

    /**
     * @param  iterable<string|null>  $paths
     */
    public function delete(iterable $paths): void
    {
        $paths = collect($paths)->filter()->unique()->values()->all();

        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    /**
     * Every private file belonging to a course (for deleting the course).
     *
     * @return list<string>
     */
    public function pathsOfCourse(Course $course): array
    {
        return LectureMaterial::query()
            ->whereIn('course_lecture_id', $course->lectures()->select('course_lectures.id'))
            ->pluck('file_path')
            ->merge(CourseActivity::whereBelongsTo($course)->pluck('attachment_path'))
            ->merge(CourseEnrollment::whereBelongsTo($course)->pluck('payment_proof_path'))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Private files of every course a member teaches, plus their own enrolment uploads (for deleting the member).
     *
     * @return list<string>
     */
    public function pathsOfUser(User $user): array
    {
        return $user->taughtCourses()->get()
            ->flatMap(fn (Course $course): array => $this->pathsOfCourse($course))
            ->merge($user->courseEnrollments()->pluck('payment_proof_path'))
            ->merge($user->activitySubmissions()->pluck('file_path'))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * "Week 1 slides (final).pptx" stays readable; slashes and control characters are removed.
     */
    private function safeName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $name));

        return $clean !== '' ? $clean : 'file';
    }
}
