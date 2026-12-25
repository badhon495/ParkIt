<?php

$defaults = require base_path('vendor/laravel/framework/config/database.php');

// Everything else uses Laravel's default, which has no setting for sslmode.
return [
    'connections' => [
        'pgsql' => [...$defaults['connections']['pgsql'], 'sslmode' => env('DB_SSLMODE', 'prefer')],
    ],
];
