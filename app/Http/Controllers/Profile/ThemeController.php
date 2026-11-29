<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateThemeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Saves the member's light / dark / system theme. The menu switch calls it with fetch (JSON);
 * the Profile page's form posts it normally.
 */
class ThemeController extends Controller
{
    public function __invoke(UpdateThemeRequest $request): JsonResponse|RedirectResponse
    {
        $request->user()->forceFill(['theme' => $request->validated('theme')])->save();

        if ($request->expectsJson()) {
            return response()->json(['theme' => $request->user()->theme->value]);
        }

        return back()->with('success', 'Theme saved.');
    }
}
