<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Only the password reset and the email confirmation use this model. Everything else reads the users table directly. */
class User extends Authenticatable
{
    use Notifiable;

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    /** Whether this account still has to open the link we emailed. With no mail server set up, nobody could, so nobody has to. */
    public static function mustConfirm(object $user): bool
    {
        return config('mail.default') !== 'log' && ! $user->email_verified_at;
    }

    public static function sendConfirmation(int $id): bool
    {
        return rescue(function () use ($id) {
            self::findOrFail($id)->sendEmailVerificationNotification();

            return true;
        }, false);
    }
}
