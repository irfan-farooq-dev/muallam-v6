<?php

namespace App\Services\Course;

use App\Enums\Course\CourseStatus;
use App\Models\Course\Course;
use App\Models\Course\CourseActivity;
use App\Models\Course\CourseQuiz;
use App\Models\Course\CourseSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * "Duplicate course": a new draft with the same details and content (sections, lessons, materials, activities,
 * quizzes), e.g. a university class and a public self-paced version of it, or next semester's class.
 *
 * Not copied: students, payments, promo codes, reviews, Q&A, updates, certificates, and anything tied to dates
 * (start and end dates, lesson times and meeting links, activity classes and due times). Files are copied, so deleting one
 * course never touches the other's files.
 */
class CourseDuplicator
{
    /**
     * Course columns that describe one run of the course, left out of the copy.
     */
    private const NOT_COPIED = [
        'slug', 'status', 'start_date', 'end_date', 'join_code', 'thumbnail', 'is_featured', 'review_note',
        'approved_at', 'approved_by', 'rating_average', 'rating_count', 'content_updated_at', 'duplicated_from_id', 'academic_term_id',
        'feedback_open', 'feedback_token', 'feedback_email_domain', 'feedback_roster_only',
    ];

    /** @var list<array{disk: string, path: string}> */
    private array $copiedFiles = [];

    public function __construct(private CourseSlugGenerator $slugs) {}

    public function duplicate(Course $source): Course
    {
        $this->copiedFiles = [];

        try {
            return DB::transaction(fn (): Course => $this->copy($source));
        } catch (\Throwable $exception) {
            // The rows were rolled back; remove the files copied for them.
            foreach ($this->copiedFiles as $file) {
                Storage::disk($file['disk'])->delete($file['path']);
            }

            throw $exception;
        }
    }

    private function copy(Course $source): Course
    {
        $course = $source->replicate(self::NOT_COPIED);
        $course->slug = $this->slugs->generate($source->title);
        $course->status = CourseStatus::Draft;
        $course->duplicatedFrom()->associate($source);
        $course->join_code = $source->isInviteOnly() ? Str::upper(Str::password(6, symbols: false)) : null;
        $course->save();

        if ($source->thumbnail) {
            $course->forceFill(['thumbnail' => $this->copyFile('public', $source->thumbnail, "courses/{$course->instructor_id}/covers")])->save();
        }

        $sectionIds = $this->copySections($source, $course);
        $this->copyActivities($source, $course, $sectionIds);
        $this->copyQuizzes($source, $course, $sectionIds);

        return $course;
    }

    /**
     * @return array<int, int> Old section id => new section id.
     */
    private function copySections(Course $source, Course $course): array
    {
        $sectionIds = [];

        foreach ($source->sections()->with('lectures.materials')->get() as $section) {
            /** @var CourseSection $newSection */
            $newSection = $section->replicate(['course_id']);
            $newSection->course()->associate($course);
            $newSection->save();
            $sectionIds[$section->getKey()] = $newSection->getKey();

            foreach ($section->lectures as $lecture) {
                $newLecture = $lecture->replicate(['course_section_id', 'scheduled_at', 'meeting_url']);
                $newLecture->section()->associate($newSection);
                $newLecture->save();

                foreach ($lecture->materials as $material) {
                    $newMaterial = $material->replicate(['course_lecture_id']);
                    $newMaterial->lecture()->associate($newLecture);

                    if ($material->file_path) {
                        $newMaterial->file_path = $this->copyFile(CourseFiles::DISK, $material->file_path, "courses/{$course->getKey()}/materials");
                    }

                    $newMaterial->save();
                }
            }
        }

        return $sectionIds;
    }

    /**
     * @param  array<int, int>  $sectionIds
     */
    private function copyActivities(Course $source, Course $course, array $sectionIds): void
    {
        foreach ($source->activities as $activity) {
            /** @var CourseActivity $newActivity */
            $newActivity = $activity->replicate(['course_id', 'course_class_session_id', 'due_at', 'marks_hidden']);
            $newActivity->course()->associate($course);
            $newActivity->course_section_id = $sectionIds[$activity->course_section_id] ?? null;

            if ($activity->attachment_path) {
                $newActivity->attachment_path = $this->copyFile(CourseFiles::DISK, $activity->attachment_path, "courses/{$course->getKey()}/activities");
            }

            $newActivity->save();
        }
    }

    /**
     * @param  array<int, int>  $sectionIds
     */
    private function copyQuizzes(Course $source, Course $course, array $sectionIds): void
    {
        foreach ($source->quizzes()->with('questions.options')->get() as $quiz) {
            /** @var CourseQuiz $newQuiz */
            $newQuiz = $quiz->replicate(['course_id']);
            $newQuiz->course()->associate($course);
            $newQuiz->course_section_id = $quiz->course_section_id ? ($sectionIds[$quiz->course_section_id] ?? null) : null;
            $newQuiz->save();

            foreach ($quiz->questions as $question) {
                $newQuestion = $question->replicate(['course_quiz_id']);
                $newQuestion->quiz()->associate($newQuiz);
                $newQuestion->save();

                foreach ($question->options as $option) {
                    $newOption = $option->replicate(['quiz_question_id']);
                    $newOption->question()->associate($newQuestion);
                    $newOption->save();
                }
            }
        }
    }

    /**
     * Copies a stored file into the new course's folder under a fresh name; returns the new path (or null if the
     * original is missing, so the copy simply has no file).
     */
    private function copyFile(string $disk, string $path, string $directory): ?string
    {
        if (! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = $directory.'/'.Str::uuid().($extension !== '' ? '.'.$extension : '');
        Storage::disk($disk)->copy($path, $newPath);
        $this->copiedFiles[] = ['disk' => $disk, 'path' => $newPath];

        return $newPath;
    }
}
