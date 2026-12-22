<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Post;
use App\Services\AssetVersions;
use App\Support\JoinReturn;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AssetVersions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Our own CSS/JS with a version in the address: @versionedAsset('css/app.css') → /css/app.css?v=1731140066
        Blade::directive('versionedAsset', fn (string $path): string => "<?php echo e(app(\\App\\Services\\AssetVersions::class)->url({$path})); ?>");

        View::composer('partials.header', fn ($view) => $view->with('navCategories', Category::forNavigation()));
        View::composer('partials.category-sidebar', fn ($view) => $view->with('sidebarCategories', Category::forNavigation()));

        // The framework's link, plus the course page to go back to for someone who signed up to join a course.
        VerifyEmail::createUrlUsing(fn (object $notifiable): string => URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            array_filter(['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification()), 'next' => JoinReturn::path()]),
        ));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Verify your Muallam email address')
            ->greeting("Hi {$notifiable->name},")
            ->line('Thanks for joining Muallam. Please confirm this is your email address by clicking the button below.')
            ->action('Verify email address', $url)
            ->line('This link expires in '.config('auth.verification.expire', 60).' minutes.')
            ->line("If you didn't create a Muallam account, you can ignore this email."));

        ResetPassword::toMailUsing(fn (object $notifiable, string $token): MailMessage => (new MailMessage)
            ->subject('Reset your Muallam password')
            ->greeting("Hi {$notifiable->name},")
            ->line('We received a request to reset the password for your Muallam account.')
            ->action('Choose a new password', route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()]))
            ->line('This link expires in '.config('auth.passwords.users.expire', 60).' minutes and can be used once.')
            ->line("If you didn't ask for this, you can ignore this email. Your password will not change."));

        Password::defaults(fn (): Password => Password::min(8)->max(72));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));

        // Per-IP ceiling across all emails; LoginRequest also locks each email + IP pair after 5 failures.
        // Guessing a restricted post's password or a share link's code: 5 tries per minute per post (or link) and IP.
        // Rate limiting runs before the {post} slug is turned into a model, so the raw slug is used as the key.
        RateLimiter::for('post-access', fn (Request $request): Limit => Limit::perMinute(5)->by(
            $request->ip().'|'.($request->route('post') instanceof Post ? $request->route('post')->slug : (string) ($request->route('post') ?? 'link:'.$request->route('token')))
        ));

        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));

        // Contact form: 2 messages a minute and 10 a day per IP.
        RateLimiter::for('contact-form', fn (Request $request): array => [
            Limit::perMinute(2)->by('minute:'.$request->ip()),
            Limit::perDay(10)->by('day:'.$request->ip()),
        ]);
    }
}
