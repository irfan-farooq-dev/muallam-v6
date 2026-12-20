<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\MaterialKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureMaterial;
use App\Models\Post;
use App\Models\User;
use App\Services\UserDeletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SyllabusTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->instructor = User::factory()->create();
        $this->course = Course::factory()->for($this->instructor, 'instructor')->create(['title' => 'Relational databases course']);
    }

    private function section(array $attributes = []): CourseSection
    {
        return CourseSection::factory()->for($this->course)->create($attributes);
    }

    private function lecture(?CourseSection $section = null, array $attributes = []): CourseLecture
    {
        return CourseLecture::factory()->for($section ?? $this->section(), 'section')->create($attributes);
    }

    private function storedFile(CourseLecture $lecture, string $name = 'week1.pdf'): LectureMaterial
    {
        $path = "courses/{$this->course->id}/materials/{$name}";
        Storage::disk('local')->put($path, 'PDF CONTENT');

        return LectureMaterial::factory()->for($lecture, 'lecture')->create(['file_path' => $path, 'original_name' => $name, 'title' => 'Week 1 slides']);
    }

    public function test_lectures_are_added_from_several_files_at_once_and_a_first_lecture_needs_no_section(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.store-in-course', $this->course), ['title' => 'Introduction'])
            ->assertSessionHasNoErrors();
        $section = $this->course->sections()->sole();
        $this->assertSame(['Lectures', ['Introduction']], [$section->title, $section->lectures()->pluck('title')->all()]);

        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.from-files', $this->course), ['files' => [
            UploadedFile::fake()->create('10-Transactions.pdf', 50, 'application/pdf'),
            UploadedFile::fake()->create('2_Normalization and keys.pptx', 50),
            UploadedFile::fake()->create('1-ER diagrams.pdf', 50, 'application/pdf'),
        ]])->assertSessionHas('success', '3 lectures added to “Lectures”, one per file.');

        $lectures = $section->lectures()->with('materials')->get();
        $this->assertSame(['Introduction', '1 ER diagrams', '2 Normalization and keys', '10 Transactions'], $lectures->pluck('title')->all());
        $this->assertSame('2_Normalization and keys.pptx', $lectures[2]->materials->sole()->original_name);
        Storage::disk('local')->assertExists($lectures[3]->materials->sole()->file_path);

        // With one section the builder shows a plain list of lectures.
        $this->actingAs($this->instructor)->get(route('instructor.courses.syllabus', $this->course))
            ->assertSee('Group lectures into weeks or modules')->assertDontSee('aria-label="Move section', false);

        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.from-files', $this->course), ['files' => [UploadedFile::fake()->create('virus.exe', 5)]])
            ->assertSessionHasErrorsIn('bulk', ['files.0']);
        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.from-files', $this->course), [
            'course_section_id' => CourseSection::factory()->create()->id, 'files' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')],
        ])->assertSessionHasErrorsIn('bulk', ['course_section_id']);
        $this->actingAs(User::factory()->create())->post(route('instructor.courses.lectures.from-files', $this->course), ['files' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]])
            ->assertForbidden();
        $this->assertSame(4, $section->lectures()->count());
    }

    public function test_only_the_instructor_and_admins_open_the_syllabus_builder(): void
    {
        $this->get(route('instructor.courses.syllabus', $this->course))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.syllabus', $this->course))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('instructor.courses.syllabus', $this->course))->assertOk();

        $this->actingAs($this->instructor)->get(route('instructor.courses.syllabus', $this->course))
            ->assertOk()->assertSee('Add lectures from files')->assertSee('No lectures yet.')->assertSee('Group lectures into weeks or modules');
    }

    public function test_sections_are_added_renamed_moved_and_deleted_with_their_files(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.sections.store', $this->course), ['title' => 'Week 1: Tables'])
            ->assertRedirect(route('instructor.courses.syllabus', $this->course).'#section-1');
        $this->actingAs($this->instructor)->post(route('instructor.courses.sections.store', $this->course), ['title' => 'Week 2: Keys']);

        [$first, $second] = $this->course->sections()->get()->all();
        $this->actingAs($this->instructor)->put(route('instructor.courses.sections.update', [$this->course, $first]), ['title' => 'Week 1: Tables and rows', 'description' => 'Basics']);
        $this->assertSame('Week 1: Tables and rows', $first->fresh()->title);

        $this->actingAs($this->instructor)->post(route('instructor.courses.sections.move', [$this->course, $second]), ['direction' => 'up']);
        $this->assertSame(['Week 2: Keys', 'Week 1: Tables and rows'], $this->course->sections()->pluck('title')->all());

        $material = $this->storedFile($this->lecture($first));
        $this->actingAs($this->instructor)->delete(route('instructor.courses.sections.destroy', [$this->course, $first]));

        $this->assertModelMissing($first);
        $this->assertDatabaseCount('course_lectures', 0);
        Storage::disk('local')->assertMissing($material->file_path);
    }

    public function test_a_section_needs_a_title_and_the_failed_form_reopens(): void
    {
        $this->actingAs($this->instructor)->from(route('instructor.courses.syllabus', $this->course))
            ->post(route('instructor.courses.sections.store', $this->course), ['title' => '', 'form' => 'new-section'])
            ->assertSessionHasErrorsIn('section', ['title' => 'Give the section a title, e.g. "Week 1: Getting started".']);
    }

    public function test_lectures_can_link_the_instructors_own_non_draft_posts_only(): void
    {
        $section = $this->section();
        $ownPost = Post::factory()->for($this->instructor)->private()->create();
        $ownDraft = Post::factory()->for($this->instructor)->draft()->create();
        $othersPost = Post::factory()->published()->create();

        foreach ([$ownDraft, $othersPost] as $refused) {
            $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.store', [$this->course, $section]), ['title' => 'Lecture', 'post_id' => $refused->id])
                ->assertSessionHasErrorsIn('lecture', ['post_id' => "Choose one of your own posts (drafts can't be linked)."]);
        }

        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.store', [$this->course, $section]), [
            'title' => 'What is a table?', 'post_id' => $ownPost->id, 'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'scheduled_at' => '2027-01-10T19:30', 'timezone' => 'Asia/Karachi', 'is_free_preview' => '1',
        ])->assertSessionHasNoErrors();

        $lecture = CourseLecture::sole();
        $this->assertTrue($lecture->post->is($ownPost));
        $this->assertTrue($lecture->is_free_preview);
        $this->assertSame('2027-01-10 14:30:00', $lecture->scheduled_at->toDateTimeString());
    }

    public function test_meeting_links_must_be_full_web_addresses(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.store', [$this->course, $this->section()]), ['title' => 'Lecture', 'meeting_url' => 'zoom meeting 123'])
            ->assertSessionHasErrorsIn('lecture', ['meeting_url' => 'Enter the full meeting link, starting with https://']);
    }

    public function test_lectures_are_edited_moved_and_deleted_with_their_files(): void
    {
        $section = $this->section();
        $first = $this->lecture($section, ['title' => 'First', 'sort_order' => 0]);
        $second = $this->lecture($section, ['title' => 'Second', 'sort_order' => 1]);

        $this->actingAs($this->instructor)->put(route('instructor.courses.lectures.update', [$this->course, $first]), ['title' => 'First, renamed'])
            ->assertRedirect(route('instructor.courses.syllabus', $this->course).'#lecture-'.$first->id);
        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.move', [$this->course, $first]), ['direction' => 'down']);
        $this->assertSame(['Second', 'First, renamed'], $section->lectures()->pluck('title')->all());

        $material = $this->storedFile($second);
        $this->actingAs($this->instructor)->delete(route('instructor.courses.lectures.destroy', [$this->course, $second]));
        $this->assertModelMissing($second);
        Storage::disk('local')->assertMissing($material->file_path);
    }

    public function test_files_are_stored_privately_and_links_need_a_title(): void
    {
        $lecture = $this->lecture();

        $this->actingAs($this->instructor)->post(route('instructor.courses.materials.store', [$this->course, $lecture]), [
            'kind' => 'file', 'file' => UploadedFile::fake()->create('Week 1 slides.pdf', 300, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $file = LectureMaterial::sole();
        $this->assertSame(MaterialKind::File, $file->kind);
        $this->assertSame('Week 1 slides', $file->title);
        $this->assertSame('Week 1 slides.pdf', $file->original_name);
        $this->assertStringStartsWith("courses/{$this->course->id}/materials/", $file->file_path);
        Storage::disk('local')->assertExists($file->file_path);
        $this->actingAs($this->instructor)->get(route('instructor.courses.syllabus', $this->course))
            ->assertOk()->assertSee('Week 1 slides')->assertSee('300.0 KB');

        $this->actingAs($this->instructor)->post(route('instructor.courses.materials.store', [$this->course, $lecture]), ['kind' => 'link', 'url' => 'https://github.com/muallam/sql'])
            ->assertSessionHasErrorsIn('material', ['title']);
        $this->actingAs($this->instructor)->post(route('instructor.courses.materials.store', [$this->course, $lecture]), ['kind' => 'file', 'file' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertSessionHasErrorsIn('material', ['file']);
        $this->actingAs($this->instructor)->post(route('instructor.courses.materials.store', [$this->course, $lecture]), ['kind' => 'link', 'title' => 'Example queries', 'url' => 'https://github.com/muallam/sql'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $lecture->materials()->count());

        $this->actingAs($this->instructor)->delete(route('instructor.courses.materials.destroy', [$this->course, $lecture, $file]));
        Storage::disk('local')->assertMissing($file->file_path);
    }

    public function test_items_of_another_course_cannot_be_reached_through_this_one(): void
    {
        $otherCourse = Course::factory()->for($this->instructor, 'instructor')->create();
        $otherSection = CourseSection::factory()->for($otherCourse)->create();
        $otherLecture = CourseLecture::factory()->for($otherSection, 'section')->create();

        $this->actingAs($this->instructor)->put(route('instructor.courses.sections.update', [$this->course, $otherSection]), ['title' => 'Hijack'])->assertNotFound();
        $this->actingAs($this->instructor)->delete(route('instructor.courses.lectures.destroy', [$this->course, $otherLecture]))->assertNotFound();
    }

    public function test_other_members_and_archived_courses_cannot_be_changed(): void
    {
        $section = $this->section();
        $this->actingAs(User::factory()->create())->post(route('instructor.courses.sections.store', $this->course), ['title' => 'Mine now'])->assertForbidden();

        $this->course->forceFill(['status' => CourseStatus::Archived])->save();
        $this->actingAs($this->instructor)->post(route('instructor.courses.lectures.store', [$this->course, $section]), ['title' => 'Too late'])->assertForbidden();
        $this->actingAs($this->instructor)->get(route('instructor.courses.syllabus', $this->course))->assertOk()->assertSee("syllabus can't be changed", false)->assertDontSee('Add a section');
    }

    public function test_downloads_are_for_the_instructor_approved_students_and_free_previews_of_listed_courses(): void
    {
        $this->course->forceFill(['status' => CourseStatus::Enrolling])->save();
        $locked = $this->storedFile($this->lecture(), 'locked.pdf');
        $preview = $this->storedFile($this->lecture(null, ['is_free_preview' => true]), 'preview.pdf');
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $waiting = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($waiting)->create();
        $url = fn (LectureMaterial $material) => route('courses.materials.download', [$this->course, $material->lecture, $material]);

        $this->get($url($locked))->assertNotFound();
        $this->actingAs($waiting)->get($url($locked))->assertNotFound();
        $this->actingAs($student)->get($url($locked))->assertOk()->assertDownload('locked.pdf');
        $this->actingAs($this->instructor)->get($url($locked))->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($url($locked))->assertOk();

        auth()->logout();
        $this->get($url($preview))->assertOk()->assertDownload('preview.pdf');

        $this->course->forceFill(['status' => CourseStatus::Draft])->save();
        $this->get($url($preview))->assertNotFound();
    }

    public function test_the_course_page_shows_free_previews_and_hides_meeting_links_from_visitors(): void
    {
        $this->course->forceFill(['status' => CourseStatus::Enrolling])->save();
        $section = $this->section(['title' => 'Week 1: Tables']);
        $preview = $this->lecture($section, ['title' => 'Preview lecture', 'is_free_preview' => true, 'summary' => 'An open lesson.', 'meeting_url' => 'https://meet.google.com/secret-link']);
        $this->storedFile($preview, 'preview.pdf');
        $this->lecture($section, ['title' => 'Locked lecture', 'summary' => 'Students only summary.']);

        $this->get(route('courses.show', $this->course))
            ->assertOk()
            ->assertDontSee('Week 1: Tables')
            ->assertSeeInOrder(['Syllabus', 'Preview lecture', 'Free preview', 'An open lesson.', 'Week 1 slides', 'Locked lecture'])
            ->assertSee('For enrolled students')
            ->assertDontSee('Students only summary.')
            ->assertDontSee('meet.google.com/secret-link');

        $this->actingAs($this->instructor)->get(route('courses.show', $this->course))
            ->assertSee('meet.google.com/secret-link')
            ->assertSee('Students only summary.');
    }

    public function test_deleting_a_course_or_its_instructor_removes_the_private_files(): void
    {
        $material = $this->storedFile($this->lecture());

        $this->actingAs($this->instructor)->delete(route('instructor.courses.destroy', $this->course));
        Storage::disk('local')->assertMissing($material->file_path);

        $course = Course::factory()->for($this->instructor, 'instructor')->enrolling()->create();
        $this->course = $course;
        $kept = $this->storedFile($this->lecture(), 'kept.pdf');
        app(UserDeletion::class)->delete($this->instructor);

        $this->assertModelMissing($course);
        Storage::disk('local')->assertMissing($kept->file_path);
    }
}
