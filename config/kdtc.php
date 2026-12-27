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

    // Private S3-compatible storage for library files (Neon Object Storage, AWS S3, Cloudflare R2...).
    // Without it the library still accepts links.
    'storage' => [
        'endpoint' => rtrim((string) env('STORAGE_ENDPOINT'), '/'),
        'region' => env('STORAGE_REGION', 'us-east-2'),
        'bucket' => env('STORAGE_BUCKET'),
        'key' => env('STORAGE_KEY'),
        'secret' => env('STORAGE_SECRET'),
    ],
    // Extensions a leader may upload, their type, and the largest size in MB.
    'uploads' => [
        'video' => ['max' => 500, 'types' => ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm']],
        'audio' => ['max' => 150, 'types' => ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg', 'wav' => 'audio/wav']],
        'document' => ['max' => 50, 'types' => ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'epub' => 'application/epub+zip', 'txt' => 'text/plain']],
    ],

    // Opens resources/certificate/template.signed, the certificate design with the signatures. Keep it out of the code.
    'certificate_key' => env('CERTIFICATE_KEY'),

    // Classes a member must take, of the ten, to graduate from Safari ya Kugundua Kusudi.
    'graduate_weeks' => 7,

    'payment_methods' => ['M-Pesa', 'Airtel Money', 'Mixx by Yas', 'HaloPesa', 'Bank', 'Cash'],
    'meeting_hours' => 3,   // how long the button of an online meeting stays after its time
    'testimony_words' => ['min' => 30, 'max' => 120],   // so that testimonies look alike
    'testimony_categories' => ['purpose', 'growth', 'family', 'healing', 'provision', 'salvation'],
];
