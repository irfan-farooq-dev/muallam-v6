<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCourseCategoryRequest;
use App\Models\Course\CourseCategory;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin > Course categories: the subjects courses are filed under, and members' suggestions waiting for approval.
 */
class CourseCategoryController extends Controller
{
    public function index(): View
    {
        $categories = CourseCategory::query()
            ->withCount('courses')
            ->with('suggestedBy:id,name,slug')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('admin.course-categories.index', [
            'categories' => $categories->reject(fn (CourseCategory $category): bool => $category->isSuggestion())->values(),
            'suggestions' => $categories->filter(fn (CourseCategory $category): bool => $category->isSuggestion())->sortByDesc('created_at')->values(),
        ]);
    }

    public function create(): View
    {
        return view('admin.course-categories.form', ['category' => new CourseCategory(['is_active' => true])]);
    }

    public function store(SaveCourseCategoryRequest $request): RedirectResponse
    {
        $category = new CourseCategory($request->validated());
        $category->sort_order = (int) CourseCategory::max('sort_order') + 1;
        $category->save();

        return redirect()->route('admin.course-categories.index')->with('success', "Course category \"{$category->name}\" added.");
    }

    public function edit(CourseCategory $courseCategory): View
    {
        return view('admin.course-categories.form', ['category' => $courseCategory->loadCount('courses')->load('suggestedBy:id,name,slug')]);
    }

    public function update(SaveCourseCategoryRequest $request, CourseCategory $courseCategory): RedirectResponse
    {
        $courseCategory->update($request->validated());

        return redirect()->route('admin.course-categories.index')->with('success', "Course category \"{$courseCategory->name}\" saved.");
    }

    /**
     * Approves a member's suggestion: it becomes active and goes to the end of the list.
     */
    public function approve(Request $request, CourseCategory $courseCategory, Notifier $notifier): RedirectResponse
    {
        $courseCategory->forceFill([
            'is_active' => true,
            'sort_order' => (int) CourseCategory::max('sort_order') + 1,
        ])->save();

        $notifier->courseCategoryApproved($courseCategory->load('suggestedBy'), $request->user());

        return redirect()->route('admin.course-categories.index')->with('success', "\"{$courseCategory->name}\" approved; instructors can now choose it.");
    }

    /**
     * Swaps the category with its neighbour above or below.
     */
    public function move(Request $request, CourseCategory $courseCategory): RedirectResponse
    {
        $request->validate(['direction' => ['required', 'in:up,down']]);

        DB::transaction(function () use ($request, $courseCategory): void {
            $ordered = CourseCategory::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereNull('suggested_by'))
                ->orderBy('sort_order')->orderBy('name')->lockForUpdate()->get()->values();
            $index = $ordered->search(fn (CourseCategory $item): bool => $item->is($courseCategory));
            $swapWith = $request->input('direction') === 'up' ? $index - 1 : $index + 1;

            if ($index === false || $swapWith < 0 || $swapWith >= $ordered->count()) {
                return;
            }

            [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];
            $ordered->each(function (CourseCategory $item, int $position): void {
                if ($item->sort_order !== $position) {
                    $item->update(['sort_order' => $position]);
                }
            });
        });

        return redirect()->route('admin.course-categories.index');
    }

    /**
     * Deletes a category, or rejects a suggestion. A category with courses cannot be deleted (hide it instead).
     */
    public function destroy(CourseCategory $courseCategory): RedirectResponse
    {
        $courseCount = $courseCategory->courses()->count();

        if ($courseCount > 0) {
            return back()->with('error', "\"{$courseCategory->name}\" has {$courseCount} ".str('course')->plural($courseCount).'; hide it instead of deleting it.');
        }

        $wasSuggestion = $courseCategory->isSuggestion();
        $courseCategory->delete();

        return redirect()->route('admin.course-categories.index')->with('success', $wasSuggestion
            ? "Suggestion \"{$courseCategory->name}\" rejected."
            : "Course category \"{$courseCategory->name}\" deleted.");
    }
}
