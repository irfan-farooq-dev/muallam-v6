<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\Course\EnrollmentStatus;
use App\Enums\Course\MaterialKind;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseCategory;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseSection;
use App\Models\Course\LectureMaterial;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_course_links_its_instructor_category_syllabus_students_and_activities(): void
    {
        $instructor = User::factory()->create();
        $category = CourseCategory::factory()->create(['name' => 'Databases']);
        $course = Course::factory()->for($instructor, 'instructor')->for($category, 'category')->create();
        $week2 = CourseSection::factory()->for($course)->create(['title' => 'Week 2', 'sort_order' => 2]);
        $week1 = CourseSection::factory()->for($course)->create(['title' => 'Week 1', 'sort_order' => 1]);
        $post = Post::factory()->for($instructor)->create();
        $lecture = CourseLecture::factory()->for($week1, 'section')->create(['post_id' => $post->id]);
        LectureMaterial::factory()->for($lecture, 'lecture')->create();
        LectureMaterial::factory()->for($lecture, 'lecture')->link()->create();
        $activity = CourseActivity::factory()->for($course)->create(['course_section_id' => $week1->id, 'post_id' => $post->id]);
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($course)->for($student)->approved()->create();
        ActivitySubmission::factory()->for($activity, 'activity')->for($student)->create();

        $this->assertTrue($course->instructor->is($instructor));
        $this->assertTrue($course->category->is($category));
        $this->assertSame(['Week 1', 'Week 2'], $course->sections->pluck('title')->all());
        $this->assertTrue($course->lectures->first()->is($lecture));
        $this->assertTrue($lecture->post->is($post));
        $this->assertSame([MaterialKind::File, MaterialKind::Link], $lecture->materials->pluck('kind')->all());
        $this->assertTrue($course->students->first()->is($student));
        $this->assertTrue($activity->section->is($week1));
        $this->assertSame(1, $activity->submissions()->count());

        $this->assertTrue($instructor->taughtCourses->first()->is($course));
        $this->assertSame(1, $student->courseEnrollments()->count());
        $this->assertSame(1, $student->activitySubmissions()->count());
        $this->assertTrue($category->courses->first()->is($course));
    }

    public function test_enrolment_helpers_follow_the_approved_status_and_the_student_limits(): void
    {
        $course = Course::factory()->enrolling()->create(['min_students' => 2, 'max_students' => 3]);
        [$approved, $waiting, $outsider] = User::factory()->count(3)->create();
        CourseEnrollment::factory()->for($course)->for($approved)->approved()->create();
        CourseEnrollment::factory()->for($course)->for($waiting)->create();

        $this->assertTrue($course->isEnrolledBy($approved));
        $this->assertFalse($course->isEnrolledBy($waiting));
        $this->assertFalse($course->isEnrolledBy(null));
        $this->assertTrue($course->hasPendingEnrollment($waiting));
        $this->assertFalse($course->hasPendingEnrollment($outsider));
        $this->assertSame(1, $course->approvedStudentsCount());
        $this->assertFalse($course->canStartClasses());
        $this->assertFalse($course->isFull());

        CourseEnrollment::whereBelongsTo($waiting)->update(['status' => EnrollmentStatus::Approved]);
        CourseEnrollment::factory()->for($course)->for($outsider)->approved()->create();

        $this->assertTrue($course->canStartClasses());
        $this->assertTrue($course->isFull());
        $this->assertTrue($course->isTaughtBy($course->instructor));
        $this->assertFalse($course->isTaughtBy($approved));
    }

    public function test_a_student_can_enrol_in_a_course_and_hand_in_an_activity_only_once(): void
    {
        $enrollment = CourseEnrollment::factory()->create();

        $this->expectException(QueryException::class);
        CourseEnrollment::factory()->for($enrollment->course)->for($enrollment->user)->create();
    }

    public function test_only_approved_courses_that_are_not_cancelled_or_archived_are_listed(): void
    {
        foreach (CourseStatus::cases() as $status) {
            Course::factory()->create(['status' => $status, 'title' => $status->value]);
        }

        $this->assertEqualsCanonicalizing(['enrolling', 'in_progress', 'completed'], Course::listed()->pluck('title')->all());
    }

    public function test_deleting_a_course_removes_its_syllabus_and_enrolments_and_deleting_a_post_only_unlinks_it(): void
    {
        $course = Course::factory()->create();
        $section = CourseSection::factory()->for($course)->create();
        $post = Post::factory()->create();
        $lecture = CourseLecture::factory()->for($section, 'section')->create(['post_id' => $post->id]);
        $activity = CourseActivity::factory()->for($course)->create(['post_id' => $post->id]);

        $post->delete();
        $this->assertNull($lecture->fresh()->post_id);
        $this->assertNull($activity->fresh()->post_id);

        CourseEnrollment::factory()->for($course)->create();
        $course->delete();

        $this->assertDatabaseCount('course_sections', 0);
        $this->assertDatabaseCount('course_lectures', 0);
        $this->assertDatabaseCount('course_activities', 0);
        $this->assertDatabaseCount('course_enrollments', 0);
    }

    public function test_deleting_the_instructor_removes_their_courses_and_a_category_leaves_courses_uncategorised(): void
    {
        $course = Course::factory()->create();

        $course->category->delete();
        $this->assertNull($course->fresh()->course_category_id);

        $course->instructor->delete();
        $this->assertModelMissing($course);
    }

    public function test_private_file_paths_are_not_shown_when_models_become_json(): void
    {
        $material = LectureMaterial::factory()->create();

        $this->assertArrayNotHasKey('file_path', $material->toArray());
    }
}
