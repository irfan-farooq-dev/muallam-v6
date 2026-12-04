<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\CourseStatus;
use App\Enums\NotificationKind;
use App\Models\Course\Course;
use App\Models\Course\CourseCertificate;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseSection;
use App\Models\Course\QuizAttempt;
use App\Models\Course\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificatesTest extends TestCase
{
    use RefreshDatabase;

    private function enrol(Course $course, string $name = 'Ayesha Khan'): CourseEnrollment
    {
        return CourseEnrollment::factory()->for($course)->for(User::factory()->create(['name' => $name]))->approved()->create();
    }

    private function passedAttempt(CourseQuiz $quiz, CourseEnrollment $enrollment): QuizAttempt
    {
        return QuizAttempt::factory()->for($quiz, 'quiz')->for($enrollment, 'enrollment')->submitted(90, true)->create();
    }

    public function test_a_self_paced_student_finishes_after_every_lesson_and_required_quiz(): void
    {
        $course = Course::factory()->enrolling()->selfPaced()->create(['title' => 'SQL from scratch']);
        $section = CourseSection::factory()->for($course)->create();
        [$first, $second] = CourseLecture::factory()->for($section, 'section')->count(2)->sequence(['sort_order' => 1], ['sort_order' => 2])->create();
        $required = CourseQuiz::factory()->for($course)->create(['course_section_id' => $section->id]);
        CourseQuiz::factory()->for($course)->create(['course_section_id' => null, 'is_required' => false]);
        $enrollment = $this->enrol($course);
        $student = $enrollment->user;

        $this->actingAs($student)->post(route('classroom.lectures.complete', [$course, $first]));
        $this->actingAs($student)->post(route('classroom.lectures.complete', [$course, $second]))->assertSessionMissing('success');
        $this->assertNull($enrollment->fresh()->completed_at, 'The required quiz is still to pass.');
        $this->actingAs($student)->get(route('classroom.show', $course))->assertSee('0 of 1 passed');

        // Unticking and ticking a lesson again re-checks once the quiz is passed.
        $this->passedAttempt($required, $enrollment);
        $this->actingAs($student)->delete(route('classroom.lectures.incomplete', [$course, $second]));
        $this->actingAs($student)->post(route('classroom.lectures.complete', [$course, $second]))
            ->assertSessionHas('success', 'You have finished the course. Congratulations!');

        $certificate = CourseCertificate::sole();
        $this->assertNotNull($enrollment->fresh()->completed_at);
        $this->assertSame(['Ayesha Khan', 'SQL from scratch', $course->instructor->name], [$certificate->student_name, $certificate->course_title, $certificate->instructor_name]);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $certificate->code);
        $this->assertSame(0, $student->notifications()->count(), 'The student just saw it happen; no notification.');

        $this->actingAs($student)->get(route('classroom.show', $course))->assertSee('You finished this course')->assertSee(route('certificates.show', $certificate->code));
        $this->actingAs($student)->get(route('learning.index'))->assertSee('Finished')->assertSee(route('certificates.show', $certificate->code));
    }

    public function test_marking_an_instructor_led_course_completed_issues_certificates_to_students_who_passed(): void
    {
        $course = Course::factory()->enrolling()->create(['status' => CourseStatus::InProgress]);
        $final = CourseQuiz::factory()->for($course)->create(['course_section_id' => null]);
        QuizQuestion::factory()->for($final, 'quiz')->withOptions(['Yes', 'No'], [0])->create();
        $passed = $this->enrol($course, 'Bilal');
        $notYet = $this->enrol($course, 'Sana');
        $this->passedAttempt($final, $passed);

        $this->actingAs($course->instructor)->post(route('instructor.courses.complete', $course))
            ->assertSessionHas('success', 'The course is marked as completed. 1 student got their certificate; students keep their access to the classroom.');

        $this->assertTrue($passed->fresh()->certificate()->exists());
        $this->assertSame(NotificationKind::CertificateIssued->value, $passed->user->notifications()->sole()->data['kind']);
        $this->assertNull($notYet->fresh()->completed_at);

        // Passing the required quiz after the course was completed finishes at once.
        $this->actingAs($notYet->user)->post(route('classroom.quizzes.start', [$course, $final]));
        $attempt = QuizAttempt::whereBelongsTo($notYet, 'enrollment')->sole();
        $this->actingAs($notYet->user)->post(route('classroom.quizzes.submit', [$course, $final, $attempt]), [
            'answers' => [$final->questions()->sole()->id => [$final->questions()->sole()->options()->where('text', 'Yes')->value('id')]],
        ])->assertSessionHas('success', 'You passed with 100% and have finished the course. Congratulations!');

        $this->assertNotNull($notYet->fresh()->completed_at);
        $this->assertSame(2, CourseCertificate::count());
        $this->actingAs($notYet->user)->get(route('learning.index'))->assertSee('Certificate');
    }

    public function test_the_instructor_issues_and_withdraws_a_certificate_by_hand(): void
    {
        $course = Course::factory()->enrolling()->create(['status' => CourseStatus::InProgress]);
        $enrollment = $this->enrol($course, 'Hamza');
        $instructor = $course->instructor;

        $this->actingAs($enrollment->user)->post(route('instructor.courses.students.complete', [$course, $enrollment]))->assertForbidden();

        $this->actingAs($instructor)->post(route('instructor.courses.students.complete', [$course, $enrollment]))
            ->assertSessionHas('success', 'Hamza has finished the course and got their certificate.');
        $certificate = CourseCertificate::sole();
        $this->assertTrue($certificate->issuedBy->is($instructor));
        $this->actingAs($instructor)->get(route('instructor.courses.students', $course))->assertSee($certificate->code);

        $this->actingAs($instructor)->delete(route('instructor.courses.students.withdraw', [$course, $enrollment]), ['reason' => 'Issued to the wrong student.'])
            ->assertSessionHas('success');
        $this->assertNull($enrollment->fresh()->completed_at);
        $this->get(route('certificates.show', $certificate->code))
            ->assertOk()
            ->assertSee('no longer valid')
            ->assertSee('Issued to the wrong student.')
            ->assertDontSee(route('certificates.download', $certificate->code));
        $this->get(route('certificates.download', $certificate->code))->assertNotFound();

        // Withdrawn certificates aren't re-issued automatically, only by the instructor (with the same ID).
        $this->actingAs($instructor)->post(route('instructor.courses.complete', $course));
        $this->assertTrue($certificate->fresh()->isRevoked());
        $this->actingAs($instructor)->post(route('instructor.courses.students.complete', [$course, $enrollment]));
        $this->assertFalse($certificate->fresh()->isRevoked());
        $this->assertSame(1, CourseCertificate::count());
    }

    public function test_courses_can_go_without_certificates(): void
    {
        $course = Course::factory()->enrolling()->selfPaced()->create(['gives_certificates' => false]);
        $lecture = CourseLecture::factory()->for(CourseSection::factory()->for($course), 'section')->create();
        $enrollment = $this->enrol($course);

        $this->actingAs($enrollment->user)->post(route('classroom.lectures.complete', [$course, $lecture]))->assertSessionHas('success');

        $this->assertNotNull($enrollment->fresh()->completed_at);
        $this->assertSame(0, CourseCertificate::count());
    }

    public function test_anyone_can_check_a_certificate_and_open_the_pdf(): void
    {
        $certificate = CourseCertificate::factory()->create(['code' => 'K7QM-4XPA-R2TB', 'student_name' => 'Zainab Ali', 'course_title' => 'Cloud basics']);

        $this->get(route('certificates.show', 'K7QM-4XPA-R2TB'))->assertOk()->assertSee('This certificate is valid.')->assertSee('Zainab Ali')->assertSee('Cloud basics');
        $this->get(route('certificates.show', 'k7qm4xpar2tb'))->assertRedirect(route('certificates.show', 'K7QM-4XPA-R2TB'));
        $this->get(route('certificates.lookup', ['code' => ' k7qm 4xpa r2tb ']))->assertRedirect(route('certificates.show', 'K7QM-4XPA-R2TB'));
        $this->get(route('certificates.lookup'))->assertOk()->assertSee('Certificate ID');
        $this->get(route('certificates.show', 'AAAA-BBBB-CCCC'))->assertNotFound()->assertSee('No certificate has the ID');

        $pdf = $this->get(route('certificates.download', 'K7QM-4XPA-R2TB'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_a_closed_self_paced_course_stays_current_until_the_student_finishes(): void
    {
        $course = Course::factory()->selfPaced()->create(['status' => CourseStatus::Completed, 'approved_at' => now(), 'title' => 'Closed course']);
        $enrollment = $this->enrol($course);

        $page = $this->actingAs($enrollment->user)->get(route('learning.index'))->assertSee('Closed to new students')->assertDontSee('>Finished<', false);
        $this->assertMatchesRegularExpression('/Current courses.*Closed course/s', $page->getContent());
    }

    public function test_the_course_form_turns_certificates_off(): void
    {
        $course = Course::factory()->create(['title' => 'Physics for beginners']);

        $this->actingAs($course->instructor)->put(route('instructor.courses.update', $course), [
            'title' => 'Physics for beginners', 'delivery_mode' => 'instructor_led', 'is_free' => '1', 'currency' => 'PKR', 'min_students' => '1', 'pass_mark' => '60',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($course->fresh()->gives_certificates);
    }
}
