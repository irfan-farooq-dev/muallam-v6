<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\JoinReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $joinPath = JoinReturn::path();

        if ($request->user()->hasVerifiedEmail()) {
            JoinReturn::forget();
        }

        return redirect()->intended($joinPath ?? route('dashboard'));
    }
}
