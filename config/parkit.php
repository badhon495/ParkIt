<?php

$areas = [
    'Dhaka' => ['adabor' => 'Adabor', 'badda' => 'Badda', 'mohakhali' => 'Mohakhali'],
    'Chittagong' => ['agrabad' => 'Agrabad', 'halishahar' => 'Halishahar', 'nasirabad' => 'Nasirabad'],
];

return [

    'divisions' => ['Dhaka' => 'Dhaka', 'Chittagong' => 'Chittagong'],

    'areas_by_division' => $areas,

    'areas' => array_merge(...array_values($areas)),

    'place_types' => ['residential' => 'Residential', 'market' => 'Market'],

    'vehicle_types' => ['Car' => 'Car', 'Bike' => 'Bike', 'Bicycle' => 'Bicycle'],

    // How long an unpaid booking keeps its hours.
    'hold_minutes' => 30,

    // How many bookings one driver can hold without paying.
    'max_unpaid' => 3,

    // ParkIt's share of each booking, in percent. Saved with the booking, so a later change leaves old ones alone.
    'commission' => (float) env('COMMISSION_PERCENT', 10),

    'support_phone' => '01533024242',

    'payment_phone' => '01533024558',

    // Whether `php artisan db:seed` also loads the demo garages and bookings.
    'demo' => env('DEMO_DATA', false),

    // Read only by the database seeder, which creates the admin account.
    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
