<?php

namespace App\Http\Controllers\Course;

use App\Http\Controllers\Controller;
use App\Http\Requests\Course\SaveQuizQuestionRequest;
use App\Models\Course\Course;
use App\Models\Course\CourseQuiz;
use App\Models\Course\QuizQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The questions of a quiz: add, edit (options keep their ids), delete and reorder.
 * Past attempts keep their scores when questions change.
 */
class InstructorQuizQuestionController extends Controller
{
    public function store(SaveQuizQuestionRequest $request, Course $course, CourseQuiz $quiz): RedirectResponse
    {
        DB::transaction(function () use ($request, $quiz): void {
            $question = new QuizQuestion($request->safe()->only(['type', 'prompt', 'explanation', 'points']));
            $question->quiz()->associate($quiz);
            $question->sort_order = (int) $quiz->questions()->max('sort_order') + 1;
            $question->save();
            $this->saveOptions($question, $request->input('options'));
        });

        return redirect()->to(route('instructor.courses.quizzes.edit', [$course, $quiz]).'#new-question')->with('success', 'Question added.');
    }

    public function update(SaveQuizQuestionRequest $request, Course $course, CourseQuiz $quiz, QuizQuestion $question): RedirectResponse
    {
        DB::transaction(function () use ($request, $question): void {
            $question->update($request->safe()->only(['type', 'prompt', 'explanation', 'points']));
            $this->saveOptions($question, $request->input('options'));
        });

        return redirect()->to(route('instructor.courses.quizzes.edit', [$course, $quiz]).'#question-'.$question->id)->with('success', 'Question saved.');
    }

    public function destroy(Course $course, CourseQuiz $quiz, QuizQuestion $question): RedirectResponse
    {
        Gate::authorize('update', $course);

        $question->delete();

        if (! $quiz->questions()->exists() && $quiz->is_published) {
            $quiz->forceFill(['is_published' => false])->save();

            return back()->with('success', 'Question deleted. The quiz has no questions left, so it is hidden from students again.');
        }

        return back()->with('success', 'Question deleted.');
    }

    public function move(Request $request, Course $course, CourseQuiz $quiz, QuizQuestion $question): RedirectResponse
    {
        Gate::authorize('update', $course);
        $request->validate(['direction' => ['required', 'in:up,down']]);

        DB::transaction(function () use ($request, $quiz, $question): void {
            $ordered = $quiz->questions()->get()->values();
            $index = $ordered->search(fn (QuizQuestion $item): bool => $item->is($question));
            $swapWith = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $swapWith < 0 || $swapWith >= $ordered->count()) {
                return;
            }

            [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];
            $ordered->each(fn (QuizQuestion $item, int $position) => $item->sort_order === $position ?: $item->forceFill(['sort_order' => $position])->save());
        });

        return redirect()->to(route('instructor.courses.quizzes.edit', [$course, $quiz]).'#question-'.$question->id);
    }

    /**
     * Updates options that kept their id, adds new ones and removes the rest.
     *
     * @param  list<array{id: int|null, text: string, is_correct: bool}>  $options
     */
    private function saveOptions(QuizQuestion $question, array $options): void
    {
        $existing = $question->options()->get()->keyBy('id');
        $kept = [];

        foreach ($options as $position => $data) {
            $option = $data['id'] !== null ? $existing->get($data['id']) : null;
            $option ??= $question->options()->make();
            $option->fill(['text' => $data['text'], 'is_correct' => $data['is_correct'], 'sort_order' => $position])->save();
            $kept[] = $option->id;
        }

        $question->options()->whereNotIn('id', $kept)->delete();
    }
}
