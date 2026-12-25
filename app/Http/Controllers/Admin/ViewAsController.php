<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course\Course;
use App\Models\User;
use App\Services\ViewAs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "View as": an admin opens the site as a member, read-only, and goes back to their own account.
 */
class ViewAsController extends Controller
{
    public function __construct(private ViewAs $viewAs) {}

    /**
     * Opens the member's dashboard, or the classroom of `course` when they are in it.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        if (! ViewAs::canView($request->user(), $user)) {
            return back()->with('error', 'Only active members can be viewed, not other admins.');
        }

        $course = Course::query()->find($request->integer('course'));

        $this->viewAs->start($request, $user);

        return $course !== null && $user->can('accessClassroom', $course)
            ? redirect()->route('classroom.show', $course)
            : redirect()->route('dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        return ViewAs::isActive($request) ? redirect($this->viewAs->stop($request)) : redirect()->route('dashboard');
    }
}
