<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\AttendanceMark;
use App\Models\Course\ClassAttendance;
use App\Models\Course\Course;
use App\Models\Course\CourseClassSession;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\Course\CourseTimetableSlot;
use App\Models\User;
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
            ->assertOk()->assertSee('Your attendance')->assertSee('1 of 2 classes')->assertSee('50%')->assertSee('Leave');

        // Leave counts as absent. Clearing a class takes it off the sheet.
        $this->actingAs($this->course->instructor)->delete(route('instructor.courses.attendance.clear', [$this->course, $first]));
        $this->actingAs($student)->get(route('classroom.schedule', $this->course))->assertSee('1 of 1 classes')->assertSee('100%');
    }
}
