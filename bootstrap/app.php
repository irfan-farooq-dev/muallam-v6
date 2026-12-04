<?php

use App\Enums\ThemePreference;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\RecordLastSeen;
use App\Http\Middleware\SignOutDeactivatedUsers;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SignOutDeactivatedUsers::class,
            RecordLastSeen::class,
        ]);

        // The theme cookie is read and written by JavaScript (public/js/theme.js), so it stays plain text.
        $middleware->encryptCookies(except: [ThemePreference::COOKIE]);

        // Stripe signs its webhook calls instead (checked in StripeWebhookController).
        $middleware->validateCsrfTokens(except: ['stripe/webhook']);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
