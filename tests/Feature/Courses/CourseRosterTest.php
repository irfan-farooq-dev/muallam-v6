<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\EnrollmentStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseEnrollment;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CourseRosterTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::factory()->enrolling()->create(['title' => 'Cloud Computing', 'join_code' => 'CC2026']);
    }

    private function csv(string $contents): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('roster.csv', $contents);
    }

    public function test_the_instructor_imports_the_university_list(): void
    {
        $instructor = $this->course->instructor;
        $fatima = User::factory()->create(['email' => 'bitf23m001@pucit.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($fatima)->approved()->create();

        $this->actingAs($instructor)->post(route('instructor.courses.roster.import', $this->course), ['file' => $this->csv(
            "\xEF\xBB\xBFSr. No.,Roll No.,Name,Email\n"
            ."1,BITF23M001,FATIMA MUSHARAF ,BITF23M001@pucit.edu.pk\n"
            ."2,bitf23m003,MUHAMMAD SAAD ZUBAIR,bitf23m003@pucit.edu.pk\n"
            ."3,,NO ROLL,x@pucit.edu.pk\n"
            ."4,BITF23M005,PAKEEZA AYESHA,not-an-email\n"
            ."5,BITF23M003,DUPLICATE,dup@pucit.edu.pk\n"
            ."\n"
        )])->assertSessionHas('warning', 'Roster imported: 2 added, 0 updated, 0 unchanged.')
            ->assertSessionHas('importErrors', ['Line 4: no roll number.', 'Line 5: "not-an-email" is not an email address.', 'Line 6: roll number BITF23M003 is also on line 3.']);

        $entries = $this->course->rosterEntries()->get();
        $this->assertSame(['BITF23M001', 'BITF23M003'], $entries->pluck('roll_number')->all());
        $this->assertSame('FATIMA MUSHARAF', $entries[0]->name);
        $this->assertTrue($entries[0]->user->is($fatima), 'Already in the course with that email: linked.');
        $this->assertNull($entries[1]->user_id);

        // Importing again updates by roll number; a list without headings works too.
        $this->actingAs($instructor)->post(route('instructor.courses.roster.import', $this->course), ['file' => $this->csv(
            "BITF23M003;MUHAMMAD SAAD ZUBAIR KHAN;bitf23m003@pucit.edu.pk\nBITF23M007;ALI HAMZA;\n"
        )])->assertSessionHas('success', 'Roster imported: 1 added, 1 updated, 0 unchanged.');
        $this->assertSame('MUHAMMAD SAAD ZUBAIR KHAN', CourseRosterEntry::where('roll_number', 'BITF23M003')->sole()->name);

        $this->actingAs($instructor)->get(route('instructor.courses.roster', $this->course))
            ->assertOk()->assertSee('3 students · 1 joined')->assertSee('Not joined')->assertSee('ALI HAMZA');
    }

    public function test_students_joining_with_a_roster_email_are_matched(): void
    {
        $entry = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M008', 'email' => 'bitf23m008@pucit.edu.pk']);
        $student = User::factory()->create(['email' => 'BITF23M008@pucit.edu.pk']);

        $this->actingAs($student)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertRedirect(route('classroom.show', $this->course));

        $this->assertTrue($entry->fresh()->user->is($student));
    }

    public function test_joining_can_be_limited_to_university_emails_and_the_roster(): void
    {
        $instructor = $this->course->instructor;
        CourseRosterEntry::factory()->for($this->course)->create(['email' => 'bitf23m001@pucit.edu.pk']);
        CourseRosterEntry::factory()->for($this->course)->dropped()->create(['email' => 'bitf23m002@pucit.edu.pk']);

        $this->actingAs($instructor)->put(route('instructor.courses.roster.settings', $this->course), ['join_email_domain' => 'not a domain'])
            ->assertSessionHasErrorsIn('settings', 'join_email_domain');
        $this->actingAs($instructor)->put(route('instructor.courses.roster.settings', $this->course), ['join_email_domain' => '@PUCIT.edu.pk', 'roster_only' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['pucit.edu.pk', true], [$this->course->fresh()->join_email_domain, $this->course->fresh()->roster_only]);

        $gmail = User::factory()->create(['email' => 'someone@gmail.com']);
        $this->actingAs($gmail)->get(route('courses.show', ['course' => $this->course, 'code' => 'CC2026']))->assertSee('Join with your pucit.edu.pk email address', false);
        $this->actingAs($gmail)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasErrors('join');

        $notListed = User::factory()->create(['email' => 'bitf23m099@student.pucit.edu.pk']);
        $this->actingAs($notListed)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasErrors('join');
        $dropped = User::factory()->create(['email' => 'bitf23m002@pucit.edu.pk']);
        $this->actingAs($dropped)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasErrors('join');

        $listed = User::factory()->create(['email' => 'bitf23m001@pucit.edu.pk']);
        $this->actingAs($listed)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasNoErrors();
        $this->assertTrue($this->course->isEnrolledBy($listed));
    }

    public function test_dropping_keeps_the_row_and_can_take_the_student_out_of_the_classroom(): void
    {
        $student = User::factory()->create(['email' => 'bitf23m005@pucit.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();
        $entry = CourseRosterEntry::factory()->for($this->course)->create(['email' => 'bitf23m005@pucit.edu.pk', 'user_id' => $student->id]);
        $instructor = $this->course->instructor;

        $this->actingAs($instructor)->post(route('instructor.courses.roster.drop', [$this->course, $entry]), [
            'dropped_on' => '2026-10-15', 'drop_reason' => 'Withdrew', 'remove_from_classroom' => '1',
        ])->assertRedirect(route('instructor.courses.roster', $this->course).'#roster-entry-'.$entry->id);

        $this->assertSame(['2026-10-15', 'Withdrew'], [$entry->fresh()->dropped_on->toDateString(), $entry->fresh()->drop_reason]);
        $this->assertSame(EnrollmentStatus::Dropped, $this->course->enrollments()->sole()->status);
        $this->actingAs($instructor)->get(route('instructor.courses.roster', $this->course))->assertSee('Dropped 15 Oct 2026');

        $this->actingAs($instructor)->post(route('instructor.courses.roster.restore', [$this->course, $entry]))
            ->assertRedirect(route('instructor.courses.roster', $this->course).'#roster-entry-'.$entry->id);
        $this->assertNull($entry->fresh()->dropped_on);
        $this->assertSame(EnrollmentStatus::Approved, $this->course->enrollments()->sole()->status);
    }

    public function test_students_who_joined_with_another_email_are_added_or_linked(): void
    {
        $instructor = $this->course->instructor;
        $ali = User::factory()->create(['name' => 'Ali Hamza', 'email' => 'ali.hamza@gmail.com']);
        $mehrab = User::factory()->create(['name' => 'Mehrab Shakeel', 'email' => 'mehrab@gmail.com']);
        CourseEnrollment::factory()->for($this->course)->for($ali)->approved()->create();
        CourseEnrollment::factory()->for($this->course)->for($mehrab)->approved()->create();
        $entry = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M007', 'name' => 'ALI HAMZA', 'email' => 'bitf23m007@pucit.edu.pk']);
        CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M009', 'name' => 'ZAINAB NOOR']);

        // One box lists them, with the closest roster name picked; roster rows carry no Link buttons.
        $this->actingAs($instructor)->get(route('instructor.courses.roster', $this->course))
            ->assertSee('Joined but not matched (2)')
            ->assertSee('<option value="'.$entry->id.'" selected>BITF23M007 · ALI HAMZA</option>', false)
            ->assertDontSee('>Link<', false);

        $this->actingAs($instructor)->post(route('instructor.courses.roster.match', $this->course), ['user_id' => $ali->id, 'roster_entry_id' => $entry->id])
            ->assertSessionHas('success', 'Ali Hamza is matched to BITF23M007.');
        $this->assertTrue($entry->fresh()->user->is($ali));
        $this->actingAs($instructor)->post(route('instructor.courses.roster.match', $this->course), ['user_id' => $mehrab->id, 'roster_entry_id' => $entry->id])->assertNotFound();

        $this->actingAs($instructor)->post(route('instructor.courses.roster.store', $this->course), [
            'roll_number' => 'bitf23m008', 'name' => 'Mehrab Shakeel', 'email' => 'mehrab@gmail.com', 'user_id' => $mehrab->id,
        ])->assertSessionHasNoErrors();
        $this->assertTrue(CourseRosterEntry::where('roll_number', 'BITF23M008')->sole()->user->is($mehrab));

        $this->actingAs($instructor)->post(route('instructor.courses.roster.store', $this->course), ['roll_number' => 'BITF23M008', 'name' => 'Copy'])
            ->assertSessionHasErrorsIn('entry', 'roll_number');
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.roster', $this->course))->assertForbidden();
    }

    public function test_a_university_email_that_starts_with_the_roll_number_is_matched(): void
    {
        $entry = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M008', 'email' => null]);
        $gmail = User::factory()->create(['email' => 'bitf23m008@gmail.com']);
        $student = User::factory()->create(['name' => 'bitf23m008', 'email' => 'bitf23m008@pucit.edu.pk']);

        // Anyone can open such a Gmail address: not matched.
        $this->actingAs($gmail)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026']);
        $this->assertNull($entry->fresh()->user_id);

        $this->course->forceFill(['roster_only' => true])->save();
        $this->actingAs($student)->post(route('courses.enroll', $this->course), ['join_code' => 'CC2026'])->assertSessionHasNoErrors();
        $this->assertTrue($entry->fresh()->user->is($student));
    }

    public function test_students_who_joined_earlier_are_matched_when_a_page_opens(): void
    {
        $students = collect(['bitf23m001', 'bitf23m002', 'bitf23m003'])->map(function (string $roll): User {
            $student = User::factory()->create(['email' => $roll.'@pucit.edu.pk']);
            CourseEnrollment::factory()->for($this->course)->for($student)->approved()->create();

            return $student;
        });
        $entries = $students->map(fn (User $student, int $index) => CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M00'.($index + 1), 'email' => null]));

        $this->actingAs($students[0])->get(route('classroom.attendance', $this->course))->assertOk()->assertDontSee('data-not-matched', false);
        $this->assertTrue($entries[0]->fresh()->user->is($students[0]));
        $this->assertNull($entries[1]->fresh()->user_id);

        $this->actingAs($this->course->instructor)->get(route('instructor.courses.roster', $this->course))->assertOk()->assertDontSee('data-not-on-roster', false);
        $this->assertTrue($entries[1]->fresh()->user->is($students[1]));
        $this->assertTrue($entries[2]->fresh()->user->is($students[2]));

        // With a domain set, only that university counts.
        $this->course->forceFill(['join_email_domain' => 'pucit.edu.pk'])->save();
        $other = User::factory()->create(['email' => 'bitf23m004@other.edu.pk']);
        CourseEnrollment::factory()->for($this->course)->for($other)->approved()->create();
        $fourth = CourseRosterEntry::factory()->for($this->course)->create(['roll_number' => 'BITF23M004', 'email' => null]);
        $this->actingAs($this->course->instructor)->get(route('instructor.courses.attendance', $this->course))->assertSee('data-unmatched-students', false);
        $this->assertNull($fourth->fresh()->user_id);
    }

    public function test_the_instructor_adds_a_member_by_email(): void
    {
        $instructor = $this->course->instructor;
        $this->course->forceFill(['roster_only' => true])->save();
        $test = User::factory()->create(['name' => 'Test Student', 'email' => 'irfan.test@pucit.edu.pk']);
        $url = route('instructor.courses.roster.members', $this->course);

        $this->actingAs($instructor)->post($url, ['member_email' => 'nobody@pucit.edu.pk'])->assertSessionHasErrorsIn('member', 'member_email');
        $this->actingAs($instructor)->post($url, ['member_email' => $instructor->email])->assertSessionHasErrorsIn('member', 'member_email');
        $this->actingAs($test)->post($url, ['member_email' => $test->email])->assertForbidden();

        $this->actingAs($instructor)->post($url, ['member_email' => 'Irfan.Test@pucit.edu.pk', 'member_roll_number' => 'test001'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Test Student is in the class.');
        $this->assertTrue($this->course->isEnrolledBy($test));
        $this->assertSame(1, $test->notifications()->count());
        $entry = $this->course->rosterEntries()->sole();
        $this->assertSame(['TEST001', 'Test Student', $test->id], [$entry->roll_number, $entry->name, $entry->user_id]);
        $this->actingAs($test)->get(route('classroom.attendance', $this->course))->assertOk()->assertDontSee('data-not-matched', false);

        // A roll number that is someone else's is refused, and nobody is enrolled half-way.
        $late = User::factory()->create();
        $this->actingAs($instructor)->post($url, ['member_email' => $late->email, 'member_roll_number' => 'TEST001'])->assertSessionHasErrorsIn('member', 'member_roll_number');
        $this->assertFalse($this->course->isEnrolledBy($late));
    }

    public function test_a_member_who_has_not_joined_is_told_how_instead_of_access_denied(): void
    {
        $student = User::factory()->create(['email' => 'bitf23m008@pucit.edu.pk']);
        $url = route('classroom.attendance', $this->course);

        // Not invited: no title, no code. A wrong code comes back to the same page.
        $this->actingAs($student)->get($url)->assertForbidden()
            ->assertSee("You haven't joined this course yet", false)->assertSee('bitf23m008@pucit.edu.pk')
            ->assertDontSee('Cloud Computing')->assertDontSee('CC2026')->assertDontSee('Access denied');
        $this->actingAs($student)->from($url)->followingRedirects()->post(route('courses.enroll', $this->course), ['join_code' => 'WRONG'])
            ->assertSee('That join code is not right.');

        // The join link was opened before: the code is filled in.
        $this->actingAs($student)->get(route('courses.show', ['course' => $this->course, 'code' => 'CC2026']))->assertOk();
        $this->actingAs($student)->get($url)->assertSee('Cloud Computing')->assertSee('value="CC2026"', false);

        $this->course->forceFill(['join_email_domain' => 'other.edu.pk'])->save();
        $this->actingAs($student)->get($url)->assertSee('Join with your other.edu.pk email address');
        $this->course->forceFill(['join_email_domain' => null])->save();

        $enrollment = CourseEnrollment::factory()->for($this->course)->for($student)->create(['status' => EnrollmentStatus::Pending]);
        $this->actingAs($student)->get($url)->assertForbidden()->assertSee('Your request is waiting');
        $enrollment->forceFill(['status' => EnrollmentStatus::Dropped])->save();
        $this->actingAs($student)->get($url)->assertForbidden()->assertSee("You're not in this class any more", false);
        $enrollment->forceFill(['status' => EnrollmentStatus::Approved])->save();
        $this->actingAs($student)->get($url)->assertOk();
    }
}
