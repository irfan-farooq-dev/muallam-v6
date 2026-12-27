<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Course\SuggestedCourses;
use App\Services\Notifier;
use App\Services\UserSlugGenerator;
use App\Support\JoinReturn;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    /**
     * How often to retry when another signup grabs the same slug at the same moment.
     */
    private const SLUG_ATTEMPTS = 3;

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, UserSlugGenerator $slugs, Notifier $notifier, SuggestedCourses $suggestions): RedirectResponse
    {
        $user = $this->createUser($request->validated(), $slugs);

        event(new Registered($user));
        $notifier->memberRegistered($user);

        Auth::login($user);
        $request->session()->regenerate();

        // Someone who came to join a course, or whose email matches one, has to verify first; the link then opens the course.
        return redirect()->route(JoinReturn::path() !== null || $suggestions->for($user)->isNotEmpty() ? 'verification.notice' : 'dashboard')
            ->with('success', "Welcome to Muallam, {$user->name}! We've sent a verification link to {$user->email}.");
    }

    /**
     * Only the validated fields are used, so extra form fields such as "role" are ignored.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    private function createUser(array $data, UserSlugGenerator $slugs): User
    {
        for ($attempt = 1; ; $attempt++) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
            $user->slug = $slugs->generate($data['name']);

            try {
                $user->save();

                return $user;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::SLUG_ATTEMPTS || User::where('email', $data['email'])->exists()) {
                    throw $exception;
                }
            }
        }
    }
}
