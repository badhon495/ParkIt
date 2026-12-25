<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerifyEmailController extends Controller
{
    public function notice()
    {
        return User::mustConfirm(DB::table('users')->find(session('user_id'))) ? view('verify_email') : redirect('/');
    }

    public function send()
    {
        return User::sendConfirmation(session('user_id'))
            ? back()->with('success', 'A new link is on its way.')
            : back()->with('error', 'The email could not be sent. Try again in a few minutes.');
    }

    /** Opened from the email, perhaps on another device, so it works without signing in. */
    public function confirm(Request $request, $id, string $hash)
    {
        $user = $request->hasValidRelativeSignature() ? DB::table('users')->find($id) : null;
        // The hash stops a link sent to an old address from confirming a new one.
        if (! $user || ! hash_equals(sha1($user->email), $hash)) {
            return redirect('/verify-email')->with('error', 'That link has expired or is not valid. Send a new one.');
        }
        DB::table('users')->where('id', $id)->update(['email_verified_at' => $user->email_verified_at ?? now()]);

        return redirect(session('user_id') ? '/profile' : '/signin')->with('success', 'Your email is confirmed.');
    }
}
