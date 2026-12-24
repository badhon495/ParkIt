<?php

// Everything not listed here uses Laravel's default. `php artisan config:publish app` shows the full file.
return [
    // Render sets RENDER_EXTERNAL_URL by itself. APP_URL wins, for a custom domain.
    'url' => env('APP_URL') ?: env('RENDER_EXTERNAL_URL', 'http://localhost'),

    'timezone' => 'Asia/Dhaka',
];
