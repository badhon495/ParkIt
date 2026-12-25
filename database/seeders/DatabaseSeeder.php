<?php

namespace Database\Seeders;

use App\Support\Contact;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /** Creates the admin account from ADMIN_EMAIL and ADMIN_PASSWORD, or resets its password. The live server runs this at every start. */
    public function run(): void
    {
        if (config('parkit.demo')) {
            $this->call(DemoSeeder::class);
        }

        ['email' => $email, 'password' => $password] = config('parkit.admin');

        if (! $email || ! $password) {
            $this->command?->warn('Set ADMIN_EMAIL and ADMIN_PASSWORD to create the admin account.');

            return;
        }

        $email = Contact::email($email);
        $current = DB::table('users')->where('email', $email)->where('type', 'admin')->value('password');
        if ($current && Hash::check($password, $current)) {
            return; // A new hash of the same password would sign the admin out.
        }
        DB::table('users')->updateOrInsert(
            ['email' => $email],
            ['name' => 'Admin', 'type' => 'admin', 'password' => Hash::make($password), 'email_verified_at' => now()]
        );
    }
}
