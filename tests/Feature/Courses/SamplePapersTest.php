<?php

namespace Tests\Feature\Courses;

use App\Enums\Course\SamplePosition;
use App\Models\Course\ActivitySamplePaper;
use App\Models\Course\ActivitySubmission;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseRosterEntry;
use App\Models\User;
use App\Services\Course\CourseFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SamplePapersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_highest_average_and_lowest_papers_are_suggested_and_their_photos_kept(): void
    {
        Storage::fake(CourseFiles::DISK);
        $course = Course::factory()->enrolling()->create();
        $quiz = CourseActivity::factory()->for($course)->create(['title' => 'Quiz 1', 'total_marks' => 10, 'due_at' => now()->subWeek()]);
        $rows = collect([['BITF23M001', 'FATIMA', 9], ['BITF23M002', 'SAAD', 6], ['BITF23M003', 'ALI', 5], ['BITF23M004', 'HINA', 2], ['BITF23M005', 'ZARA', null]])
            ->map(function (array $student) use ($course, $quiz): CourseRosterEntry {
                [$roll, $name, $marks] = $student;
                $entry = CourseRosterEntry::factory()->for($course)->create(['roll_number' => $roll, 'name' => $name]);

                if ($marks !== null) {
                    ActivitySubmission::factory()->for($quiz, 'activity')->graded($marks)->create(['user_id' => null, 'course_roster_entry_id' => $entry->id]);
                }

                return $entry;
            });
        $instructor = $course->instructor;

        // Absent students and marks below 1 are not papers to sample.
        foreach ([['BITF23M006', true], ['BITF23M007', false]] as [$roll, $isAbsent]) {
            $entry = CourseRosterEntry::factory()->for($course)->create(['roll_number' => $roll]);
            ActivitySubmission::factory()->for($quiz, 'activity')->graded(0)->create(['user_id' => null, 'course_roster_entry_id' => $entry->id, 'is_absent' => $isAbsent]);
        }

        // Average 5.5: Ali (5) and Saad (6) are as near; the first roll number wins.
        $this->actingAs($instructor)->get(route('instructor.courses.activities.samples', [$course, $quiz]))
            ->assertOk()
            ->assertSee('average of the papers 5.5')
            ->assertSee('Suggested: FATIMA (BITF23M001), 9')
            ->assertSee('Suggested: SAAD (BITF23M002), 6')
            ->assertSee('Suggested: HINA (BITF23M004), 2');

        $this->actingAs($instructor)->post(route('instructor.courses.activities.samples.store', [$course, $quiz]), [
            'position' => 'highest', 'course_roster_entry_id' => $rows[0]->id,
            'files' => [UploadedFile::fake()->image('page1.jpg'), UploadedFile::fake()->image('page2.jpg')],
        ])->assertSessionHas('success', 'Highest sample paper saved (2 files).');

        $papers = $quiz->samplePapers()->get();
        $this->assertCount(2, $papers);
        $this->assertSame([SamplePosition::Highest, $rows[0]->id], [$papers[0]->position, $papers[0]->course_roster_entry_id]);
        Storage::disk(CourseFiles::DISK)->assertExists($papers[0]->file_path);
        $this->actingAs($instructor)->get(route('instructor.courses.activities.samples.file', [$course, $quiz, $papers[0]]))->assertOk();

        // Another student for the same place replaces the earlier paper and its files.
        $this->actingAs($instructor)->post(route('instructor.courses.activities.samples.store', [$course, $quiz]), [
            'position' => 'highest', 'course_roster_entry_id' => $rows[1]->id, 'files' => [UploadedFile::fake()->create('paper.pdf', 100, 'application/pdf')],
        ]);
        $this->assertSame([$rows[1]->id], $quiz->samplePapers()->pluck('course_roster_entry_id')->all());
        Storage::disk(CourseFiles::DISK)->assertMissing($papers[0]->file_path);

        $this->actingAs($instructor)->post(route('instructor.courses.activities.samples.store', [$course, $quiz]), [
            'position' => 'lowest', 'course_roster_entry_id' => $rows[3]->id, 'files' => [UploadedFile::fake()->create('notes.docx', 10)],
        ])->assertSessionHasErrorsIn('samples', ['files.0']);
        $other = CourseRosterEntry::factory()->create();
        $this->actingAs($instructor)->post(route('instructor.courses.activities.samples.store', [$course, $quiz]), [
            'position' => 'lowest', 'course_roster_entry_id' => $other->id, 'files' => [UploadedFile::fake()->image('p.jpg')],
        ])->assertSessionHasErrorsIn('samples', ['course_roster_entry_id']);

        $paper = ActivitySamplePaper::sole();
        $this->actingAs(User::factory()->create())->get(route('instructor.courses.activities.samples.file', [$course, $quiz, $paper]))->assertForbidden();
        $this->actingAs($instructor)->delete(route('instructor.courses.activities.samples.destroy', [$course, $quiz, $paper]))->assertSessionHas('success');
        $this->assertSame(0, ActivitySamplePaper::count());
        Storage::disk(CourseFiles::DISK)->assertMissing($paper->file_path);
    }
}
