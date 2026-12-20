<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Profile > Teaching: whether the member teaches courses, which shows the Teaching menu and the dashboard's
 * getting-started steps. Turning it off hides them; courses stay as they are.
 */
class TeachingController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $teaches = (bool) $request->validate(['teaches_courses' => ['required', 'boolean']])['teaches_courses'];

        $request->user()->forceFill(['teaches_courses' => $teaches])->save();

        return redirect()->to(route('profile.edit').'#teaching')->with('success', $teaches
            ? 'Teaching is on: find your courses under Teaching in the menu.'
            : 'Teaching is off: the Teaching menu is hidden. Your courses stay as they are.');
    }
}
