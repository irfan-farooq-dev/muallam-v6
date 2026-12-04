<?php

namespace Tests\Feature\Courses;

use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseQuestion;
use App\Models\Course\CourseQuestionReply;
use App\Models\Course\CourseSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseQuestionsTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private User $student;

    private User $classmate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create();
        $this->student = CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => 'Ayesha']))->approved()->create()->user;
        $this->classmate = CourseEnrollment::factory()->for($this->course)->for(User::factory()->create(['name' => 'Bilal']))->approved()->create()->user;
    }

    public function test_a_student_asks_and_the_instructor_answers(): void
    {
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($this->course), 'section')->create(['title' => 'Joins']);
        $instructor = $this->course->instructor;

        $this->actingAs($this->student)->get(route('classroom.show', [$this->course, $lecture]))->assertSee(route('classroom.questions.index', [$this->course, 'lecture' => $lecture->id]), false);
        $this->actingAs($this->student)->post(route('classroom.questions.store', $this->course), ['title' => '', 'body' => ''])->assertSessionHasErrorsIn('question', ['title', 'body']);
        $this->actingAs($this->student)->post(route('classroom.questions.store', $this->course), [
            'title' => 'Why do I get duplicate rows?', 'body' => 'My LEFT JOIN returns each row twice.', 'course_lecture_id' => $lecture->id,
        ]);

        $question = CourseQuestion::sole();
        $this->assertTrue($question->lecture->is($lecture));
        $this->assertSame(NotificationKind::QuestionAsked->value, $instructor->notifications()->sole()->data['kind']);

        // Everyone in the course sees it.
        $this->actingAs($this->classmate)->get(route('classroom.questions.index', $this->course))->assertSee('Why do I get duplicate rows?')->assertSee('Unanswered');
        $this->actingAs($this->classmate)->post(route('classroom.questions.reply', [$this->course, $question]), ['body' => 'Same here!']);
        $this->assertNull($question->fresh()->answered_at, "A classmate's reply doesn't answer it.");

        $this->actingAs($instructor)->post(route('classroom.questions.reply', [$this->course, $question]), ['body' => 'The joined table has two matching rows; add a condition.']);
        $question->refresh();
        $this->assertNotNull($question->answered_at);
        $this->assertSame(2, $question->replies_count);
        $this->assertSame(2, $this->student->notifications()->where('data->kind', NotificationKind::QuestionAnswered->value)->count());

        $this->actingAs($this->student)->get(route('classroom.questions.show', [$this->course, $question]))
            ->assertOk()->assertSee('add a condition.')->assertSee('Instructor')->assertSee('Answered');
        $this->actingAs($this->student)->get(route('classroom.questions.index', [$this->course, 'show' => 'unanswered']))->assertDontSee('Why do I get duplicate rows?');
        $this->actingAs($instructor)->get(route('instructor.courses.students', $this->course))->assertSee('Q&amp;A', false);
    }

    public function test_deleting_the_instructors_reply_makes_it_unanswered_again(): void
    {
        $question = CourseQuestion::factory()->for($this->course)->for($this->student)->create();
        $this->actingAs($this->course->instructor)->post(route('classroom.questions.reply', [$this->course, $question]), ['body' => 'Answer']);
        $reply = CourseQuestionReply::sole();

        $this->actingAs($this->classmate)->delete(route('classroom.questions.replies.destroy', [$this->course, $question, $reply]))->assertForbidden();
        $this->actingAs($this->course->instructor)->delete(route('classroom.questions.replies.destroy', [$this->course, $question, $reply]));

        $this->assertNull($question->fresh()->answered_at);
        $this->assertSame(0, $question->fresh()->replies_count);
    }

    public function test_only_people_in_the_course_take_part_and_authors_delete_their_own(): void
    {
        $question = CourseQuestion::factory()->for($this->course)->for($this->student)->create();
        $outsider = User::factory()->create();
        $otherCourse = Course::factory()->enrolling()->create();

        $this->actingAs($outsider)->get(route('classroom.questions.index', $this->course))->assertForbidden();
        $this->actingAs($outsider)->post(route('classroom.questions.store', $this->course), ['title' => 'Hi', 'body' => 'Hello'])->assertForbidden();
        $this->actingAs($this->student)->get(route('classroom.questions.show', [$otherCourse, $question]))->assertNotFound();

        $this->actingAs($this->classmate)->delete(route('classroom.questions.destroy', [$this->course, $question]))->assertForbidden();
        $this->actingAs($this->student)->delete(route('classroom.questions.destroy', [$this->course, $question]))->assertRedirect(route('classroom.questions.index', $this->course));
        $this->assertModelMissing($question);
    }
}
