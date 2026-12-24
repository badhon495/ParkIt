<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SignupController extends Controller
{
    public function showForm()
    {
        return session('user_id') ? redirect('/') : view('signup');
    }

    public function register(Request $request)
    {
        $request->merge(['email' => Contact::email($request->email), 'phone' => Contact::phone($request->phone)]);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => ['required', 'string', Contact::PHONE_RULE, 'unique:users,phone'],
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'type' => 'required|in:user,owner',
        ]);

        $id = DB::table('users')->insertGetId([
            ...$data,
            'password' => Hash::make($data['password']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (User::mustConfirm(DB::table('users')->find($id))) {
            User::sendConfirmation($id); // If this fails, the page they see after signing in can send another.

            return redirect('/signin')->with('success', "Account created. Open the link we sent to {$data['email']}, then sign in.");
        }

        return redirect('/signin')->with('success', 'Account created. Sign in to continue.');
    }
}
