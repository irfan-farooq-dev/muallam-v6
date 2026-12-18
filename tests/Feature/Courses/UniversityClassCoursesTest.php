<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseReview;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureMaterial;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use App\Services\Course\CourseFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UniversityClassCoursesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_invite_only_course_page_opens_only_for_invited_people(): void
    {
        $course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'join_code' => 'CC2026']);
        $student = CourseEnrollment::factory()->for($course)->approved()->create()->user;

        $this->get(route('courses.show', $course))->assertNotFound();
        $this->get(route('courses.show', ['course' => $course, 'code' => 'WRONG1']))->assertNotFound();
        $this->get(route('courses.index'))->assertDontSee('Cloud Computing');

        // The join link opens it, and the browser remembers it (e.g. after signing in).
        $this->get(route('courses.show', ['course' => $course, 'code' => 'cc2026']))->assertOk()->assertSee('Cloud Computing');
        $this->get(route('courses.show', $course))->assertOk();

        $this->flushSession();
        $this->actingAs($student)->get(route('courses.show', $course))->assertOk();
        $this->actingAs($course->instructor)->get(route('courses.show', $course))->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get(route('courses.show', $course))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('courses.show', $course))->assertNotFound();
    }

    public function test_free_preview_lessons_of_an_invite_only_course_stay_closed(): void
    {
        $course = Course::factory()->enrolling()->create(['join_code' => 'CC2026']);
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($course), 'section')->create(['is_free_preview' => true]);

        $this->assertFalse(User::factory()->create()->can('viewLecture', [$course, $lecture]));
    }

    public function test_the_instructor_saves_the_class_details_and_students_see_them(): void
    {
        $course = Course::factory()->enrolling()->create(['join_code' => 'CC2026', 'start_date' => now()->addWeek()]);

        $this->actingAs($course->instructor)->put(route('instructor.courses.update', $course), [
            'title' => $course->title, 'delivery_mode' => 'instructor_led', 'is_free' => '1', 'currency' => 'PKR', 'min_students' => '1',
            'start_date' => $course->start_date->toDateString(), 'pass_mark' => '60', 'is_invite_only' => '1', 'join_code' => 'CC2026',
            'degree_program' => ' BS Information  Technology ', 'batch' => 'BSIT 2023-27', 'semester_number' => '7', 'class_section' => 'Morning F23 M OC',
        ])->assertSessionHasNoErrors();

        $course->refresh();
        $this->assertSame(['BS Information Technology', 'BSIT 2023-27', 7, 'Morning F23 M OC'], [$course->degree_program, $course->batch, $course->semester_number, $course->class_section]);

        $this->actingAs($course->instructor)->get(route('courses.show', $course))
            ->assertSee('BS Information Technology · BSIT 2023-27 · Semester 7 · Morning F23 M OC');
    }

    public function test_duplicating_copies_the_content_into_a_new_draft(): void
    {
        Storage::fake(CourseFiles::DISK);
        Storage::fake('public');

        $source = Course::factory()->enrolling()->create([
            'title' => 'Cloud Computing', 'join_code' => 'CC2026', 'start_date' => now()->addWeek(), 'is_featured' => true,
            'thumbnail' => 'courses/1/covers/cover.webp', 'degree_program' => 'BS Information Technology',
        ]);
        Storage::disk('public')->put($source->thumbnail, 'image');
        $section = CourseSection::factory()->for($source)->create(['title' => 'Week 1']);
        $lecture = CourseLecture::factory()->for($section, 'section')->create([
            'title' => 'What is the cloud?', 'scheduled_at' => now()->addWeek(), 'meeting_url' => 'https://meet.example.com/x',
        ]);
        $material = LectureMaterial::factory()->for($lecture, 'lecture')->create(['file_path' => 'courses/1/materials/notes.pdf']);
        Storage::disk(CourseFiles::DISK)->put($material->file_path, 'pdf');
        CourseActivity::factory()->for($source)->create(['title' => 'Lab 1', 'course_section_id' => $section->id, 'activity_type' => 'Lab']);
        $quiz = CourseQuiz::factory()->for($source)->create(['course_section_id' => $section->id, 'title' => 'Week 1 quiz']);
        QuizQuestion::factory()->for($quiz, 'quiz')->withOptions()->create();
        CourseEnrollment::factory()->for($source)->approved()->create();
        CourseReview::factory()->for($source)->create();

        $this->actingAs(User::factory()->create())->post(route('instructor.courses.duplicate', $source))->assertForbidden();
        $response = $this->actingAs($source->instructor)->post(route('instructor.courses.duplicate', $source));

        $copy = Course::whereKeyNot($source->id)->sole();
        $response->assertRedirect(route('instructor.courses.edit', $copy));

        $this->assertSame(['Cloud Computing', CourseStatus::Draft, null, false, 'BS Information Technology'], [$copy->title, $copy->status, $copy->start_date, $copy->is_featured, $copy->degree_program]);
        $this->assertNotSame($source->slug, $copy->slug);
        $this->assertTrue($copy->duplicatedFrom->is($source));
        $this->assertTrue($copy->isInviteOnly());
        $this->assertNotSame('CC2026', $copy->join_code, 'The copy gets its own join code.');
        $this->assertSame([0, 0], [$copy->enrollments()->count(), $copy->reviews()->count()]);

        $copiedLecture = $copy->lectures()->sole();
        $this->assertSame(['What is the cloud?', null, null], [$copiedLecture->title, $copiedLecture->scheduled_at, $copiedLecture->meeting_url]);
        $copiedMaterial = $copiedLecture->materials()->sole();
        $this->assertNotSame($material->file_path, $copiedMaterial->file_path);
        Storage::disk(CourseFiles::DISK)->assertExists($copiedMaterial->file_path);
        Storage::disk('public')->assertExists($copy->thumbnail);
        $this->assertNotSame($source->thumbnail, $copy->thumbnail);

        $copiedSection = $copy->sections()->sole();
        $copiedActivity = $copy->activities()->sole();
        $this->assertSame(['Lab 1', $copiedSection->id, null], [$copiedActivity->title, $copiedActivity->course_section_id, $copiedActivity->due_at]);
        $copiedQuiz = $copy->quizzes()->sole();
        $this->assertSame($copiedSection->id, $copiedQuiz->course_section_id);
        $this->assertSame(3, $copiedQuiz->questions()->sole()->options()->count());

        // The original is untouched.
        $this->assertSame(1, $source->lectures()->count());
        Storage::disk(CourseFiles::DISK)->assertExists($material->file_path);
    }
}
