<?php

use App\Http\Middleware\ContentPolicy;
use App\Http\Middleware\RejectBrokenText;
use App\Http\Middleware\RequireAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [ContentPolicy::class, RejectBrokenText::class]);
        // Laravel leaves only fields named "password" alone. Sign-in would then refuse a new password with a space at either end.
        $middleware->trimStrings(except: ['new_password', 'new_password_confirmation']);
        // Only the https flag. Trusting the address too would let anyone fake it and dodge the sign-in limit.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
        $middleware->alias(['account' => RequireAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
