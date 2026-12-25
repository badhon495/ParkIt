<?php

use App\Support\Contact;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Sign-in and password reset now look emails up in lower case, and phone numbers without spaces or +88. */
    public function up(): void
    {
        DB::table('users')->select('id', 'email', 'phone')->orderBy('id')->each(function ($user) {
            if ($user->phone !== Contact::phone($user->phone)) {
                DB::table('users')->where('id', $user->id)->update(['phone' => Contact::phone($user->phone)]);
            }

            $email = mb_strtolower(trim($user->email));
            if ($email !== $user->email && ! DB::table('users')->where('email', $email)->where('id', '<>', $user->id)->exists()) {
                DB::table('users')->where('id', $user->id)->update(['email' => $email]);
            }
        });
    }

    public function down(): void
    {
        // The old spelling is not kept, and nothing depends on it.
    }
};
