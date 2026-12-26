<?php

return [
    // true = fill the system with sample people and show one-tap demo accounts on the login page.
    // Never switch this on where real member details are kept.
    'demo' => (bool) env('DEMO_MODE', false),

    // First administrator, created by: php artisan kdtc:admin
    'admin' => [
        'name' => env('ADMIN_NAME', 'KDTC Administrator'),
        'phone' => env('ADMIN_PHONE'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'payment_methods' => ['M-Pesa', 'Airtel Money', 'Mixx by Yas', 'HaloPesa', 'Bank', 'Cash'],
    'testimony_categories' => ['purpose', 'growth', 'family', 'healing', 'provision', 'salvation'],
];
