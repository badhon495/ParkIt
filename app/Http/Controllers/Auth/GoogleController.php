<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SigninController;
use App\Support\Contact;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function redirectToGoogle()
    {
        abort_unless(config('services.google.client_id'), 404);

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback()
    {
        abort_unless(config('services.google.client_id'), 404);

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Exception $e) {
            report($e);

            return redirect('/signin')->with('error', 'Google sign-in did not finish. Try again, or use your password.');
        }

        $user = DB::table('users')->where('email', Contact::email($googleUser->getEmail()))->first();

        if (! $user) {
            return redirect('/signup')->with('error', 'No account uses this Google email yet. Create one below.');
        }

        return SigninController::start($user);
    }
}
