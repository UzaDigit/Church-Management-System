<?php

return [
    // true = fill the system with sample people and show one-tap demo accounts on the login page.
    // Never switch this on where real member details are kept.
    'demo' => (bool) env('DEMO_MODE', false),
    // true = the copy where changes are looked at before the real site gets them: a bar says so, and search engines leave it out.
    'test_site' => (bool) env('TEST_SITE', false),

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
        // Only what Reader.vue can show: these are read inside KDTC and never downloaded.
        'document' => ['max' => 50, 'types' => ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'txt' => 'text/plain']],
    ],

    // What may be sent in a chat. The largest sizes are in config/operating.php.
    'chat' => [
        'image' => ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'],
        'voice' => ['webm' => 'audio/webm', 'm4a' => 'audio/mp4', 'mp4' => 'audio/mp4', 'mp3' => 'audio/mpeg', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg'],
        'file' => ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'csv' => 'text/csv',
            'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'txt' => 'text/plain'],
    ],
    // The files that tell which town an internet address belongs to (App\Support\PlaceOfAddress). In the container the Dockerfile puts them there.
    'places' => env('PLACES_PATH', base_path('node_modules/@ip-location-db/dbip-city-mmdb')),

    // The live connection of the chat (realtime/server.js). docker/start.sh sets both. Without them the chat asks for news every few seconds.
    'realtime' => ['url' => env('REALTIME_URL'), 'key' => env('REALTIME_KEY')],

    // Opens resources/certificate/template.signed, the certificate design with the signatures. Keep it out of the code.
    'certificate_key' => env('CERTIFICATE_KEY'),


];
