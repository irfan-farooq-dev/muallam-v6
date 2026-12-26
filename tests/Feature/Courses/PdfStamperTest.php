<?php

namespace Tests\Feature\Courses;

use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Services\Pdf\PdfStamper;
use FPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

class PdfStamperTest extends TestCase
{
    use RefreshDatabase;

    private function makePdf(int $pages = 2): string
    {
        $pdf = new FPDF;
        $pdf->SetFont('Helvetica', '', 14);

        for ($page = 1; $page <= $pages; $page++) {
            $pdf->AddPage($page === 2 ? 'L' : 'P');
            $pdf->Cell(0, 10, "Lesson notes, page {$page}");
        }

        return $pdf->Output('S');
    }

    private function pageSizes(string $path): array
    {
        $reader = new Fpdi;
        $count = $reader->setSourceFile($path);

        return collect(range(1, $count))
            ->map(fn (int $page): array => array_map(fn ($value) => round($value, 1), array_slice($reader->getTemplateSize($reader->importPage($page)), 0, 2)))
            ->all();
    }

    public function test_every_page_is_stamped_and_keeps_its_size(): void
    {
        config(['app.url' => 'https://www.muallam.com']);
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $original = $this->makePdf());
        $sizesBefore = $this->pageSizes($path);

        $this->assertTrue(app(PdfStamper::class)->stamp($path));

        $stamped = (string) file_get_contents($path);
        $this->assertNotSame($original, $stamped);
        $this->assertStringContainsString('/ExtGState', $stamped);
        $this->assertStringContainsString('/Creator (muallam.com)', $stamped);
        $this->assertSame($sizesBefore, $this->pageSizes($path));

        unlink($path);
    }

    public function test_a_file_it_cannot_read_is_left_as_it_was(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, 'not really a pdf');

        $this->assertFalse(app(PdfStamper::class)->stamp($path));
        $this->assertSame('not really a pdf', file_get_contents($path));

        unlink($path);
    }

    public function test_uploaded_lesson_pdfs_are_stamped_and_other_files_are_not(): void
    {
        Storage::fake('local');
        $course = Course::factory()->enrolling()->create();
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        $pdf = UploadedFile::fake()->createWithContent('Notes.pdf', $this->makePdf(1));
        $text = UploadedFile::fake()->createWithContent('Notes.txt', 'plain notes');

        $this->actingAs($course->instructor)->post(route('instructor.courses.materials.store', [$course, $lecture]), ['kind' => 'file', 'file' => $pdf])->assertRedirect();
        $this->actingAs($course->instructor)->post(route('instructor.courses.materials.store', [$course, $lecture]), ['kind' => 'file', 'file' => $text])->assertRedirect();

        [$storedPdf, $storedText] = $lecture->materials()->orderBy('id')->get()->all();
        $this->assertStringContainsString('/ExtGState', Storage::disk('local')->get($storedPdf->file_path));
        $this->assertSame(Storage::disk('local')->size($storedPdf->file_path), $storedPdf->file_size);
        $this->assertSame('plain notes', Storage::disk('local')->get($storedText->file_path));
    }

    public function test_a_students_pdf_is_stamped_when_downloaded_and_kept_as_it_was(): void
    {
        Storage::fake('local');
        $course = Course::factory()->enrolling()->create();
        $activity = CourseActivity::factory()->for($course)->create(['is_published' => true]);
        Storage::disk('local')->put('courses/1/submissions/work.pdf', $original = $this->makePdf(1));
        $submission = ActivitySubmission::factory()->for($activity, 'activity')->create(['file_path' => 'courses/1/submissions/work.pdf', 'original_name' => 'My work.pdf']);

        $response = $this->actingAs($course->instructor)->get(route('classroom.activities.submission-file', [$course, $activity, $submission]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('My work.pdf');

        $this->assertTrue(app(PdfStamper::class)->isStamped($response->streamedContent()));
        $this->assertSame($original, Storage::disk('local')->get('courses/1/submissions/work.pdf'));
    }
}
