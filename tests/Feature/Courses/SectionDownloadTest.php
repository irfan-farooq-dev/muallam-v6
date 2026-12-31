<?php

namespace Tests\Feature\Courses;

use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureMaterial;
use App\Models\User;
use App\Services\Pdf\PdfStamper;
use FPDF;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class SectionDownloadTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseSection $section;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing']);
        $this->section = CourseSection::factory()->for($this->course)->create(['title' => 'Post/Midterm']);
        $this->student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($this->student)->approved()->create();
    }

    private function file(string $name, ?string $content = 'CONTENT', ?CourseSection $section = null): LectureMaterial
    {
        $lecture = CourseLecture::factory()->for($section ?? $this->section, 'section')->create();
        $path = 'courses/materials/'.uniqid('', true).'.'.pathinfo($name, PATHINFO_EXTENSION);

        if ($content !== null) {
            Storage::disk('local')->put($path, $content);
        }

        return LectureMaterial::factory()->for($lecture, 'lecture')->create(['file_path' => $path, 'original_name' => $name]);
    }

    private function url(): string
    {
        return route('classroom.sections.files', [$this->course, $this->section]);
    }

    /**
     * @return array<string, string> file name => content
     */
    private function unzip(TestResponse $response): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $files[$zip->getNameIndex($index)] = $zip->getFromIndex($index);
        }

        $zip->close();
        @unlink($response->baseResponse->getFile()->getPathname());

        return $files;
    }

    public function test_all_files_of_the_section_come_in_one_zip(): void
    {
        $pdf = new FPDF;
        $pdf->AddPage();
        $this->file('Lecture 14.pdf', $pdf->Output('S'));
        $this->file('slides.pptx', 'FIRST');
        $this->file('Slides.pptx', 'SECOND');
        $this->file('gone.pdf', null);
        LectureMaterial::factory()->link()->for($this->section->lectures()->first(), 'lecture')->create();
        $this->file('pre-midterm.pdf', section: CourseSection::factory()->for($this->course)->create());

        $response = $this->actingAs($this->student)->get($this->url())->assertOk()->assertDownload('Cloud Computing - Post Midterm.zip');
        $files = $this->unzip($response);

        $this->assertSame(['Lecture 14.pdf', 'slides.pptx', 'Slides (2).pptx'], array_keys($files));
        $this->assertSame('SECOND', $files['Slides (2).pptx']);
        $this->assertTrue(app(PdfStamper::class)->isStamped($files['Lecture 14.pdf']));
    }

    public function test_only_students_the_instructor_and_admins_download_it(): void
    {
        $this->file('one.txt');

        $this->get($this->url())->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($this->url())->assertForbidden();
        $this->unzip($this->actingAs($this->course->instructor)->get($this->url())->assertOk());

        $other = CourseSection::factory()->create();
        $this->actingAs($this->student)->get(route('classroom.sections.files', [$this->course, $other]))->assertNotFound();
    }

    public function test_a_section_without_files_has_no_zip(): void
    {
        $this->file('gone.pdf', null);

        $this->actingAs($this->student)->get($this->url())->assertNotFound();
    }

    public function test_the_classroom_and_the_syllabus_offer_it_when_there_are_several_files(): void
    {
        $this->file('one.pdf');
        $pages = [route('classroom.show', $this->course), route('instructor.courses.syllabus', $this->course)];

        foreach ($pages as $page) {
            $this->actingAs($this->course->instructor)->get($page)->assertOk()->assertDontSee('data-section-files', false);
        }

        $this->file('two.pdf');

        foreach ($pages as $page) {
            $this->actingAs($this->course->instructor)->get($page)->assertOk()->assertSee($this->url());
        }
    }
}
