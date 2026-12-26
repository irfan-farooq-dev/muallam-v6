<?php

namespace App\Services\Course;

use App\Models\Course\ActivitySamplePaper;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\LectureMaterial;
use App\Models\User;
use App\Services\Pdf\PdfStamper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Course files on the private "local" disk (storage/app/private): lecture materials, activity attachments,
 * payment proofs and submissions. Every PDF that is downloaded carries the site's watermark (PdfStamper): instructors'
 * PDFs are stamped when uploaded, all others on the way out. Files are never public; controllers check permission and
 * then stream them with download(). The database deletes rows by cascade, so callers collect file paths first and delete them here.
 */
class CourseFiles
{
    public const DISK = 'local';

    public function __construct(private readonly PdfStamper $stamper) {}

    /**
     * @return array{file_path: string, original_name: string, mime_type: string|null, file_size: int}
     */
    public function storeMaterial(Course $course, UploadedFile $file): array
    {
        $extension = Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $path = $file->storeAs("courses/{$course->getKey()}/materials", Str::uuid().'.'.$extension, self::DISK);
        $isStamped = $this->stampIfPdf($path, $extension);

        return [
            'file_path' => $path,
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $isStamped ? (int) Storage::disk(self::DISK)->size($path) : (int) $file->getSize(),
        ];
    }

    /**
     * A file the instructor attaches to an activity (starter code, worksheet).
     *
     * @return array{attachment_path: string, attachment_name: string}
     */
    public function storeActivityAttachment(Course $course, UploadedFile $file): array
    {
        $extension = $this->extension($file);
        $path = $file->storeAs("courses/{$course->getKey()}/activities", Str::uuid().'.'.$extension, self::DISK);
        $this->stampIfPdf($path, $extension);

        return [
            'attachment_path' => $path,
            'attachment_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
        ];
    }

    /**
     * A student's handed-in file, seen by the student, the instructor and admins.
     *
     * @return array{file_path: string, original_name: string, mime_type: string|null}
     */
    public function storeSubmission(Course $course, UploadedFile $file): array
    {
        return [
            'file_path' => $file->storeAs("courses/{$course->getKey()}/submissions", Str::uuid().'.'.$this->extension($file), self::DISK),
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getClientMimeType(),
        ];
    }

    /**
     * A photo or PDF of a sample paper, seen only by the instructor and admins.
     *
     * @return array{file_path: string, original_name: string, mime_type: string|null}
     */
    public function storeSamplePaper(Course $course, UploadedFile $file): array
    {
        return [
            'file_path' => $file->storeAs("courses/{$course->getKey()}/samples", Str::uuid().'.'.$this->extension($file), self::DISK),
            'original_name' => Str::limit($this->safeName($file->getClientOriginalName()), 250, ''),
            'mime_type' => $file->getClientMimeType(),
        ];
    }

    /**
     * Instructors' PDFs (lesson notes, worksheets) are stamped once, when uploaded; students' files are kept as handed in.
     */
    private function stampIfPdf(string $path, string $extension): bool
    {
        return $extension === 'pdf' && $this->stamper->stamp(Storage::disk(self::DISK)->path($path));
    }

    /**
     * Sends a private file (404 when it is gone). A PDF without the watermark gets it in the copy that is sent; the
     * stored file stays as it was uploaded.
     */
    public function download(?string $path, ?string $name, bool $inline = false): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($path && $disk->exists($path), 404);

        $name ??= 'file';
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];

        if (Str::lower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf' && ! $this->stamper->isStamped($content = (string) $disk->get($path))) {
            $content = $this->stamper->stampContent($content);

            return response()->stream(function () use ($content): void {
                echo $content;
            }, 200, $headers + [
                'Content-Type' => 'application/pdf',
                'Content-Length' => (string) strlen($content),
                'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, str_replace(['%', '/', '\\'], '', Str::ascii($name)) ?: 'file.pdf'),
            ]);
        }

        return $inline ? $disk->response($path, $name, $headers) : $disk->download($path, $name, $headers);
    }

    private function extension(UploadedFile $file): string
    {
        return Str::lower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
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
            ->merge(ActivitySubmission::whereIn('course_activity_id', CourseActivity::whereBelongsTo($course)->select('id'))->pluck('file_path'))
            ->merge(ActivitySamplePaper::whereIn('course_activity_id', CourseActivity::whereBelongsTo($course)->select('id'))->pluck('file_path'))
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
