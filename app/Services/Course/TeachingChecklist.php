<?php

namespace App\Services\Course;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\User;

/**
 * The dashboard's "Getting started" steps for a member who teaches, worked out from their latest course:
 * what is set up and what is left, each step linking to the page that does it. Null once every step is done.
 */
class TeachingChecklist
{
    /**
     * @return array{course: Course|null, steps: list<array{label: string, hint: string, done: bool, url: string}>}|null
     */
    public function for(User $user): ?array
    {
        if (! $user->teachesCourses()) {
            return null;
        }

        $course = $user->taughtCourses()
            ->whereNotIn('status', [CourseStatus::Archived, CourseStatus::Cancelled])
            ->latest('updated_at')
            ->first();

        if ($course === null) {
            return [
                'course' => null,
                'steps' => [[
                    'label' => 'Create your first course',
                    'hint' => 'A university class you teach, or a course anyone can take at their own speed.',
                    'done' => false,
                    'url' => route('instructor.courses.create'),
                ]],
            ];
        }

        $steps = $course->isSelfPaced() ? $this->selfPacedSteps($course) : $this->classSteps($course);

        return collect($steps)->every('done') ? null : ['course' => $course, 'steps' => $steps];
    }

    /**
     * @return list<array{label: string, hint: string, done: bool, url: string}>
     */
    private function classSteps(Course $course): array
    {
        return [
            $this->step('Add your lectures', 'Upload your slides at once; one lecture per file.', $course->lectures()->exists(), route('instructor.courses.syllabus', $course)),
            $this->step('Set the class timetable', 'Your weekly days, times and room; the classes are made for you.', $course->timetableSlots()->exists(), route('instructor.courses.schedule', $course)),
            $this->step('Add your students', 'Import the class list (roll numbers and names) from a CSV.', $course->rosterEntries()->exists(), route('instructor.courses.roster', $course)),
            $this->step('Send it for review', 'Once approved, students can join with your join code.', $course->status !== CourseStatus::Draft, route('instructor.courses.edit', $course)),
            $this->step('Take attendance', 'Mark the first class, or import the attendance sheet you kept so far.', $course->classSessions()->whereHas('attendances')->exists(), route('instructor.courses.attendance', $course)),
            $this->step('Set the marks scheme', 'One click gives the university scheme (sessional 25, midterm 35, final 40).', $course->assessments()->exists(), route('instructor.courses.results', $course)),
        ];
    }

    /**
     * @return list<array{label: string, hint: string, done: bool, url: string}>
     */
    private function selfPacedSteps(Course $course): array
    {
        return [
            $this->step('Add your lectures', 'Videos, notes or files; upload several files at once.', $course->lectures()->exists(), route('instructor.courses.syllabus', $course)),
            $this->step('Send it for review', 'Once approved, the course appears in the course list.', $course->status !== CourseStatus::Draft, route('instructor.courses.edit', $course)),
            $this->step('Welcome your first student', 'Share the course page link.', $course->approvedStudentsCount() > 0, route('courses.show', $course)),
        ];
    }

    /**
     * @return array{label: string, hint: string, done: bool, url: string}
     */
    private function step(string $label, string $hint, bool $done, string $url): array
    {
        return ['label' => $label, 'hint' => $hint, 'done' => $done, 'url' => $url];
    }
}
