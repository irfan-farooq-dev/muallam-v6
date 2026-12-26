<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AttendanceMark;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseLecture;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\CourseSection;
use App\Models\Course\CourseTimetableSlot;
use App\Models\User;
use App\Services\Course\CourseAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClassAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private CourseRosterEntry $fatima;

    private CourseRosterEntry $saad;

    private CourseRosterEntry $ayesha;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-10-20 18:00');

        $this->course = Course::factory()->enrolling()->create([
            'title' => 'Cloud Computing', 'code' => 'EI-339', 'degree_program' => 'BS IT', 'batch' => 'BSIT 2023-27',
            'semester_number' => 7, 'class_section' => 'Morning',
        ]);
        CourseTimetableSlot::factory()->for($this->course)->create(['weekday' => 2]);
        CourseTimetableSlot::factory()->for($this->course)->create(['weekday' => 4]);
        $this->fatima = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M001', 'name' => 'FATIMA MUSHARAF']);
        $this->saad = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M003', 'name' => '=SAAD ZUBAIR']);
        $this->ayesha = CourseRosterEntry::factory()->for($this->course)->dropped('2026-10-14')->create(['roll_number' => 'BITF23M005', 'name' => 'PAKEEZA AYESHA']);
    }

    private function classOn(string $date): CourseClassSession
    {
        return CourseClassSession::factory()->for($this->course)->create(['held_on' => $date]);
    }

    public function test_the_instructor_takes_attendance_and_dropped_students_need_none(): void
    {
        $instructor = $this->course->instructor;
        $first = $this->classOn('2026-10-13');
        $second = $this->classOn('2026-10-15');
        $future = $this->classOn('2026-10-22');
        CourseClassSession::factory()->for($this->course)->cancelled()->create(['held_on' => '2026-10-19']);

        $today = $this->classOn('2026-10-20');

        $this->actingAs($instructor)->get(route('instructor.courses.attendance', $this->course))
            ->assertOk()->assertSee('0 of 4 classes conducted')->assertSee('Take attendance')
            ->assertSee(route('instructor.courses.attendance.take', [$this->course, $today]))
            ->assertDontSee(route('instructor.courses.attendance.take', [$this->course, $future]));

        $this->actingAs($instructor)->get(route('instructor.courses.attendance.take', [$this->course, $first]))
            ->assertOk()->assertSee('Attendance: Tuesday 13 October 2026');
        $this->actingAs($instructor)->put(route('instructor.courses.attendance.record', [$this->course, $first]), ['marks' => [
            $this->fatima->id => 'present', $this->saad->id => 'absent', $this->ayesha->id => 'leave',
        ]])->assertRedirect(route('instructor.courses.attendance', $this->course))
            ->assertSessionHas('success', 'Attendance saved for Tuesday 13 Oct: 2 students.');

        // Ayesha is dropped: no marks on any class, before or after her drop date, and a mark sent for her is ignored.
        $this->actingAs($instructor)->get(route('instructor.courses.attendance.take', [$this->course, $second]))->assertSee('Dropped');
        $this->actingAs($instructor)->put(route('instructor.courses.attendance.record', [$this->course, $second]), ['marks' => [
            $this->fatima->id => 'leave', $this->saad->id => 'present', $this->ayesha->id => 'present',
        ]]);
        $this->assertSame(4, ClassAttendance::count());
        $this->assertSame(0, $this->ayesha->attendances()->count());

        // Retaking replaces the marks.
        $this->actingAs($instructor)->put(route('instructor.courses.attendance.record', [$this->course, $second]), ['marks' => [
            $this->fatima->id => 'leave', $this->saad->id => 'absent',
        ]]);
        $this->assertSame(AttendanceMark::Absent, $second->attendances()->where('course_roster_entry_id', $this->saad->id)->sole()->status);

        $this->actingAs($instructor)->get(route('instructor.courses.attendance', $this->course))
            ->assertSee('2 of 4 classes conducted')->assertSee('Below 75% is shown in red.')->assertSee('Absences')
            ->assertSeeInOrder(['data-sheet-row="BITF23M003"', 'data-absences>2</td>', 'data-sheet-row="BITF23M005"', 'Dropped', 'data-absences>–</td>'], false);

        // Future and called-off classes can't be taken; marks must be P, A or L.
        $this->actingAs($instructor)->get(route('instructor.courses.attendance.take', [$this->course, $future]))->assertNotFound();
        $this->actingAs($instructor)->put(route('instructor.courses.attendance.record', [$this->course, $first]), ['marks' => [$this->fatima->id => 'NA']])
            ->assertSessionHasErrors('marks.'.$this->fatima->id);

        $this->actingAs(User::factory()->create())->get(route('instructor.courses.attendance', $this->course))->assertForbidden();
    }

    public function test_rows_with_many_absences_are_highlighted(): void
    {
        foreach (range(1, 9) as $day) {
            $class = $this->classOn(sprintf('2026-10-%02d', $day));
            ClassAttendance::factory()->for($class, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'absent']);
            ClassAttendance::factory()->for($class, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => $day <= 7 ? 'leave' : 'present']);
        }

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance', $this->course))
            ->assertOk()
            ->assertSee('class="absences-high"', false)
            ->assertSeeInOrder(['class="absences-warning"', 'data-tip="=SAAD ZUBAIR · BITF23M003"'], false)
            ->assertSee('data-tip="FATIMA MUSHARAF · BITF23M001 · Thu 1 Oct: Absent"', false)
            ->assertSee('9 or more absences')->assertSee('7–8 absences');
    }

    public function test_the_csv_follows_the_university_layout(): void
    {
        $first = $this->classOn('2026-10-13');
        $second = $this->classOn('2026-10-15');
        $this->classOn('2026-10-22');
        ClassAttendance::factory()->for($first, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'present']);
        ClassAttendance::factory()->for($first, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'absent']);
        ClassAttendance::factory()->for($first, 'classSession')->for($this->ayesha, 'rosterEntry')->create(['status' => 'present']);
        ClassAttendance::factory()->for($second, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'leave']);
        ClassAttendance::factory()->for($second, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);

        $response = $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance.export', $this->course));

        $response->assertOk()->assertDownload('ei-339-cloud-computing-morning-attendance.csv');
        $csv = str_replace("\xEF\xBB\xBF", '', $response->streamedContent());
        $lines = array_map(
            fn (string $line): string => implode('|', str_getcsv($line, ',', '"', '')),
            array_values(array_filter(explode("\n", $csv))),
        );

        $this->assertSame([
            'Course Name|Cloud Computing',
            'Course Code|EI-339',
            'Degree Program|BS IT',
            'Batch|BSIT 2023-27',
            'Teacher|'.$this->course->instructor->name,
            'Semester|Semester 7',
            'Section|Morning',
            'Days|Tuesday, Thursday',
            'Total Lectures|3',
            'Conducted Lectures|2',
            'Sr No|Roll No|Name|13/10/2026|15/10/2026|No. of Presents|No. of Absences|%',
            '1|BITF23M001|FATIMA MUSHARAF|P|L|1|1|50',
            "2|BITF23M003|'=SAAD ZUBAIR|A|P|1|1|50",
            '3|BITF23M005|PAKEEZA AYESHA|||||Dropped',
        ], $lines);
    }

    public function test_students_see_their_own_attendance(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $this->saad->forceFill(['user_id' => $student->id])->save();
        $first = $this->classOn('2026-10-13');
        $second = $this->classOn('2026-10-15');
        ClassAttendance::factory()->for($first, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'leave']);
        ClassAttendance::factory()->for($second, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);
        ClassAttendance::factory()->for($second, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'present']);

        $this->actingAs($student)->get(route('classroom.schedule', $this->course))
            ->assertOk()->assertDontSee('1 of 2 classes')
            ->assertSee(route('classroom.attendance', $this->course));
        $this->actingAs($student)->get(route('classroom.show', $this->course))->assertOk()->assertSee('data-my-attendance', false)->assertSee('1 of 2 classes');
        $this->actingAs($student)->get(route('classroom.attendance', $this->course))
            ->assertOk()->assertSee('=SAAD ZUBAIR')->assertDontSee('FATIMA')->assertSee('Attendance 50%')->assertSee('below 75%')
            ->assertSeeInOrder(['October 2026', 'tile-warning', '13', 'Leave', 'tile-success', '15', 'Present', 'Thu 15 Oct 2026', 'Tue 13 Oct 2026'], false);

        // Leave counts as absent. Clearing a class takes it off the sheet.
        $this->actingAs($this->course->instructor)->delete(route('instructor.courses.attendance.clear', [$this->course, $first]));
        $this->actingAs($student)->get(route('classroom.show', $this->course))->assertSee('1 of 1 classes')->assertSee('100%');
    }

    public function test_classes_without_a_mark_count_for_a_student_added_late(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $this->saad->forceFill(['user_id' => $student->id])->save();

        foreach (['2026-10-06', '2026-10-08', '2026-10-13', '2026-10-15'] as $day) {
            ClassAttendance::factory()->for($class = $this->classOn($day), 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'present']);
        }
        ClassAttendance::factory()->for($class, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);

        $this->actingAs($student)->get(route('classroom.attendance', $this->course))
            ->assertOk()->assertSee('Attendance 25%')->assertSee('Present in 1 of 4 classes')->assertSee('3 classes have no mark for you yet');
        $rows = collect(app(CourseAttendance::class)->sheet($this->course)['rows'])->keyBy(fn (array $row): string => $row['entry']->roll_number);
        $this->assertSame([1, 0, 3, 4, 25.0], array_values(collect($rows['BITF23M003'])->only(['presents', 'absences', 'unmarked', 'counted', 'percent'])->all()));
        $this->assertSame(100.0, $rows['BITF23M001']['percent']);
        $this->assertNull($rows['BITF23M005']['percent']);
    }

    public function test_students_not_matched_to_the_roster_are_told_and_the_instructor_is_warned(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        ClassAttendance::factory()->for($this->classOn('2026-10-13'), 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);

        $this->actingAs($student)->get(route('classroom.attendance', $this->course))
            ->assertOk()->assertSee('matched to the class list yet')->assertSee($student->email)->assertDontSee('SAAD');
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance', $this->course))
            ->assertSee('1 student who joined is')->assertSee(route('instructor.courses.roster', $this->course));

        // Matched: the warning goes and the attendance shows.
        $this->saad->forceFill(['user_id' => $student->id])->save();
        $this->actingAs($student)->get(route('classroom.attendance', $this->course))->assertSee('Attendance 100%');
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance', $this->course))->assertDontSee('data-unmatched-students', false);

        // A dropped student sees no marks; the instructor goes to the full sheet; others can't look.
        $this->saad->forceFill(['dropped_on' => '2026-10-14'])->save();
        $this->actingAs($student)->get(route('classroom.attendance', $this->course))->assertSee('marked as dropped')->assertDontSee('data-attendance-chart', false);
        $this->actingAs($this->course->instructor)->get(route('classroom.attendance', $this->course))->assertRedirect(route('instructor.courses.attendance', $this->course));
        $this->actingAs(User::factory()->create())->get(route('classroom.attendance', $this->course))->assertForbidden();
    }

    public function test_dates_with_activities_are_highlighted(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $this->saad->forceFill(['user_id' => $student->id])->save();
        $lab = $this->classOn('2026-10-13');
        $due = $this->classOn('2026-10-15');
        $plain = $this->classOn('2026-10-19');

        foreach ([$lab, $due, $plain] as $class) {
            ClassAttendance::factory()->for($class, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);
        }

        // The chosen class wins over the due day; without one the class on the due day is used, but not for
        // assignments: they are done at home.
        CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Lab', 'title' => 'EC2 basics', 'course_class_session_id' => $lab->id, 'due_at' => '2026-10-19 10:00']);
        CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Viva', 'title' => 'Oral test', 'due_at' => '2026-10-15 10:00']);
        CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Assignment', 'title' => 'Cloud report', 'due_at' => '2026-10-15 18:00']);
        CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Quiz', 'title' => 'Secret quiz', 'course_class_session_id' => $plain->id, 'is_published' => false]);

        $this->actingAs($student)->get(route('classroom.attendance', $this->course))
            ->assertOk()->assertSeeInOrder(['data-bs-title="Tue 13 Oct · Lab: EC2 basics"', 'data-bs-title="Thu 15 Oct · Viva: Oral test"', 'data-attendance-list'], false)
            ->assertSee('bi-pc-display')->assertDontSee('Secret quiz')->assertDontSee('Cloud report');
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance', $this->course))
            ->assertSee('data-tip="Tuesday 13 October 2026 · Lab: EC2 basics"', false)
            ->assertSee('data-tip="Thursday 15 October 2026 · Viva: Oral test"', false)
            ->assertSee('data-tip="Monday 19 October 2026 · Quiz: Secret quiz (draft)"', false);
    }

    public function test_activities_are_not_linked_while_their_marks_are_hidden(): void
    {
        $student = User::factory()->create();
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $this->saad->forceFill(['user_id' => $student->id])->save();
        $class = $this->classOn('2026-10-13');
        ClassAttendance::factory()->for($class, 'classSession')->for($this->saad, 'rosterEntry')->create(['status' => 'present']);
        $quiz = CourseActivity::factory()->for($this->course)->create(['activity_type' => 'Quiz', 'title' => 'Quiz 1', 'course_class_session_id' => $class->id]);
        $quiz->forceFill(['marks_hidden' => true])->save();
        $link = route('classroom.activities.show', [$this->course, $quiz]);

        $this->actingAs($student)->get(route('classroom.attendance', $this->course))
            ->assertOk()->assertSee('Quiz: Quiz 1')->assertSee('data-marks-hidden-note', false)->assertDontSee($link);

        $lesson = CourseLecture::factory()->for(CourseSection::factory()->for($this->course), 'section')->create(['title' => 'EC2 and S3']);
        $class->update(['course_lecture_id' => $lesson->id, 'room' => 'Lab 4']);
        ClassAttendance::factory()->for($class, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => 'absent']);
        $this->actingAs($student)->get($link)->assertOk()
            ->assertSeeInOrder(['Tuesday 13 October 2026', 'Lab 4', 'Lesson that day', 'EC2 and S3', 'Your attendance', 'Present'])
            ->assertDontSee('FATIMA')->assertDontSee('>Absent<', false);

        $quiz->forceFill(['marks_hidden' => false])->save();
        $this->actingAs($student)->get(route('classroom.attendance', $this->course))->assertSee($link)->assertDontSee('data-marks-hidden', false);
    }

    public function test_the_instructor_chooses_the_class_of_an_activity(): void
    {
        $instructor = $this->course->instructor;
        $class = $this->classOn('2026-10-13');
        $other = CourseClassSession::factory()->create();
        $data = ['activity_type' => 'Lab', 'title' => 'EC2 basics', 'total_marks' => 10, 'hand_in' => 'none', 'is_published' => 1];

        $this->actingAs($instructor)->get(route('instructor.courses.activities.create', $this->course))->assertOk()->assertSee('Held in class on')->assertSee('Tue 13 Oct 2026');
        $this->actingAs($instructor)->post(route('instructor.courses.activities.store', $this->course), [...$data, 'course_class_session_id' => $other->id])
            ->assertSessionHasErrors('course_class_session_id');
        $this->actingAs($instructor)->post(route('instructor.courses.activities.store', $this->course), [...$data, 'course_class_session_id' => $class->id])
            ->assertSessionHas('success', "“EC2 basics” is added (it was already held or due, so students weren't notified).");
        $this->assertSame($class->id, $this->course->activities()->sole()->course_class_session_id);
    }

    public function test_one_students_attendance_is_marked_for_all_classes_on_one_page(): void
    {
        $instructor = $this->course->instructor;
        [$first, $second, $third, $notTaken] = [$this->classOn('2026-10-06'), $this->classOn('2026-10-08'), $this->classOn('2026-10-13'), $this->classOn('2026-10-15')];

        foreach ([$first, $second, $third] as $class) {
            ClassAttendance::factory()->for($class, 'classSession')->for($this->fatima, 'rosterEntry')->create(['status' => AttendanceMark::Present]);
        }

        $page = route('instructor.courses.attendance.student', [$this->course, $this->saad]);
        $this->actingAs($instructor)->get(route('instructor.courses.attendance', $this->course))->assertOk()->assertSee($page);
        $this->actingAs($instructor)->get($page)->assertOk()
            ->assertSee('data-student-class="'.$first->id.'"', false)->assertDontSee('data-student-class="'.$notTaken->id.'"', false)
            ->assertSee(route('instructor.courses.attendance.take', [$this->course, $notTaken]));

        $record = route('instructor.courses.attendance.student.record', [$this->course, $this->saad]);
        $this->actingAs($instructor)->put($record, ['marks' => [$first->id => 'present', $second->id => 'absent', $third->id => '', $notTaken->id => 'present']])
            ->assertRedirect(route('instructor.courses.attendance', $this->course))->assertSessionHasNoErrors();
        $this->assertSame([$first->id => 'present', $second->id => 'absent'], $this->saad->attendances()->orderBy('course_class_session_id')->get()->mapWithKeys(fn (ClassAttendance $mark): array => [$mark->course_class_session_id => $mark->status->value])->all());
        $this->assertSame(3, $this->fatima->attendances()->count(), 'Other students keep theirs.');

        // Emptying a mark takes it away.
        $this->actingAs($instructor)->put($record, ['marks' => [$second->id => '']]);
        $this->assertSame([$first->id], $this->saad->attendances()->pluck('course_class_session_id')->all());

        $this->actingAs($instructor)->put($record, ['marks' => [$first->id => 'maybe']])->assertSessionHasErrors('marks.'.$first->id);
        $this->actingAs($instructor)->put(route('instructor.courses.attendance.student.record', [$this->course, $this->ayesha]), ['marks' => [$first->id => 'present']])->assertStatus(409);
        $this->actingAs(User::factory()->create())->get($page)->assertForbidden();
        $other = CourseRosterEntry::factory()->create();
        $this->actingAs($instructor)->get(route('instructor.courses.attendance.student', [$this->course, $other]))->assertNotFound();
    }
}
