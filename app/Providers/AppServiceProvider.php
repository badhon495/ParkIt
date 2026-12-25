<?php

namespace App\Providers;

use App\Support\Contact;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // SQLite then waits its turn. By default two visitors at once can get "database is locked".
        config(['database.connections.sqlite.transaction_mode' => 'IMMEDIATE']);
        // Identity documents open only through the admin page. Laravel would otherwise add its own web address for them.
        config(['filesystems.disks.local.serve' => false]);
    }

    public function boot(): void
    {
        Paginator::defaultView('pagination::bootstrap-3');
        // Capped, because an absurd page number overflows the database offset.
        Paginator::currentPageResolver(fn ($name = 'page') => min(max((int) filter_var(request()->query($name), FILTER_VALIDATE_INT), 1), 1_000_000));

        // Behind a proxy that handles https, requests look like http, and browsers block http styles.
        if (str_starts_with(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Keyed by account as well as IP: behind a proxy every visitor can share one IP.
        // The second limit stops one visitor from trying a common password on many accounts.
        // On Render, Cloudflare puts the visitor's address in the CF-Connecting-IP header.
        $visitor = fn (Request $request) => $request->header('CF-Connecting-IP') ?: $request->ip();
        RateLimiter::for('signin', fn (Request $request) => array_map(
            fn (Limit $limit) => $limit->response(fn () => back()->withInput($request->only('login'))->withErrors([
                'login' => 'Too many attempts. Wait a minute, then try again.',
            ])),
            [
                Limit::perMinute(5)->by(Contact::phone(Contact::email(is_string($request->login) ? $request->login : '')).'|'.$request->ip()),
                Limit::perMinute(30)->by('visitor|'.$visitor($request)),
            ]
        ));
        RateLimiter::for('forms', fn (Request $request) => Limit::perMinute(10)->by($visitor($request)));

        // Built from APP_URL, so a forged Host header cannot redirect the link.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/')
            .route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));
        VerifyEmail::createUrlUsing(fn ($user) => rtrim(config('app.url'), '/').URL::temporarySignedRoute(
            'verification.verify', now()->addDay(), ['id' => $user->id, 'hash' => sha1($user->email)], absolute: false));
    }
}
