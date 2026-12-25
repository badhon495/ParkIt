<?php

namespace App\Http\Controllers;

use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function sendLink(Request $request)
    {
        $request->merge(['email' => Contact::email($request->email)]);
        $email = $request->validate(['email' => 'required|string|email']);

        try {
            Password::sendResetLink($email);
        } catch (\Exception $e) {
            report($e); // Mail is only attempted for real accounts, so an error page would reveal them.
        }

        // Same answer either way, so the form does not reveal who has an account.
        return back()->with('success', 'If that email has an account, a reset link is on its way. It works for one hour.');
    }

    public function showReset(Request $request, string $token)
    {
        return view('reset_password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->merge(['email' => Contact::email($request->email)]);
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $status = Password::reset($data, fn ($user, $password) => $user->forceFill([
            'password' => $password,
            'email_verified_at' => $user->email_verified_at ?? now(), // The link reached them, so the address is theirs.
        ])->save());

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This reset link has expired or does not match the email. Request a new one.']);
        }

        return redirect('/signin')->with('success', 'Password changed. Sign in with the new one.');
    }
}
