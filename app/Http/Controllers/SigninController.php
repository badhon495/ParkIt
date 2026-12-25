<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireAccount;
use App\Models\User;
use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SigninController extends Controller
{
    public function showForm()
    {
        return session('user_id') ? redirect('/') : view('signin');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login' => 'required|string', // phone or email
            'password' => 'required|string',
        ]);

        // Phone numbers are not unique in older data, so check every match.
        $user = DB::table('users')
            ->where('email', Contact::email($request->login))
            ->orWhereIn('phone', [$request->login, Contact::phone($request->login)])
            ->get()
            ->first(fn ($user) => $user->password && Hash::check($request->password, $user->password));

        if (! $user) {
            return back()
                ->withErrors(['login' => 'That email or phone number and password do not match.'])
                ->withInput($request->only('login'));
        }

        return self::start($user);
    }

    /** Opens a session for the user and sends them to the page they wanted, or their own start page. */
    public static function start(object $user)
    {
        session()->regenerate();
        RequireAccount::remember($user);
        if ($user->suspended_at) {
            return redirect()->route('previous-parking')->with('error', User::SUSPENDED.config('parkit.support_phone').'.');
        }

        return redirect()->intended(match ($user->type) {
            'admin' => '/admin',
            'owner' => '/owner/dashboard',
            default => '/find-parking',
        });
    }

    public function logout(Request $request)
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/signin')->with('success', 'You are signed out.');
    }
}
