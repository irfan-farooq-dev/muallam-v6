<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ViewAs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    public function __invoke(Request $request, ViewAs $viewAs): RedirectResponse
    {
        // An admin viewing the site as a member goes back to their own account; the member stays signed in elsewhere.
        if (ViewAs::isActive($request)) {
            return redirect($viewAs->stop($request));
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been logged out.');
    }
}
