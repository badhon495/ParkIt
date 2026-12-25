<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RequireAccount
{
    /** Reloads the account each time, so a deleted user or a changed role takes effect at once. */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $userId = session('user_id');
        $user = $userId ? DB::table('users')->where('id', $userId)->first() : null;

        // The key changes with the password, which signs out every other device.
        if (! $user || session('user_key') !== self::key($user)) {
            self::forget();

            return redirect()->guest('/signin')->with('error', 'Sign in to continue.');
        }

        self::remember($user);

        // They paid for these, so they can still use or cancel them.
        if ($user->suspended_at) {
            return $request->routeIs('previous-parking', 'order-confirmation', 'booking.cancel')
                ? $next($request)
                : redirect()->route('previous-parking')->with('error', User::SUSPENDED.config('parkit.support_phone').'.');
        }

        // They can still correct a mistyped address, or delete the account.
        if (User::mustConfirm($user) && ! $request->is('verify-email', 'profile', 'profile/*')) {
            return redirect('/verify-email');
        }

        if ($roles && ! in_array(session('user_type'), $roles, true)) {
            abort(403);
        }

        return $next($request);
    }

    public static function remember(object $user): void
    {
        session([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_type' => $user->type ?? 'user',
            'user_phone' => $user->phone ?? '',
            'user_email' => $user->email,
            'user_key' => self::key($user),
        ]);
    }

    private static function key(object $user): string
    {
        return hash_hmac('sha256', (string) $user->password, config('app.key'));
    }

    private static function forget(): void
    {
        session()->forget(['user_id', 'user_name', 'user_type', 'user_phone', 'user_email', 'user_key']);
    }
}
