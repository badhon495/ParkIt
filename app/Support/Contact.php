<?php

namespace App\Support;

/** One spelling for each email and phone number, so the same person always matches. */
class Contact
{
    public const PHONE_RULE = 'regex:/^\+?[0-9]{6,15}$/';

    public static function email(mixed $email): mixed
    {
        return is_string($email) ? mb_strtolower(trim($email)) : $email;
    }

    /** "+880 1711-223344" and "8801711223344" both become "01711223344". Other countries keep their code. */
    public static function phone(mixed $phone): mixed
    {
        return is_string($phone)
            ? preg_replace('/^(?:\+|00)?880?(?=1[0-9]{9}$)/', '0', preg_replace('/[\s().-]+/', '', $phone))
            : $phone;
    }
}
