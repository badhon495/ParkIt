<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class AdminLog
{
    /** Records what an admin did. Does nothing for anyone else, because owners share some pages with admins. */
    public static function add(string $action): void
    {
        if (session('user_type') === 'admin') {
            DB::table('admin_log')->insert(['admin_name' => session('user_name') ?? 'Admin', 'action' => $action, 'created_at' => now()]);
        }
    }

    /** "name, phone": the fields that a form is about to change. */
    public static function changes(object $old, array $new): string
    {
        $changed = array_filter(array_keys($new), fn ($field) => property_exists($old, $field) && $new[$field] != $old->$field);
        $names = array_map(fn ($field) => str_replace('_', ' ', $field), array_diff($changed, ['updated_at']));

        return $names ? implode(', ', $names) : 'nothing';
    }
}
