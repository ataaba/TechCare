<?php

return [

    /* Rôle PostgreSQL utilisé par l'application, soumis à la Row Level Security. */
    'database_app_role' => env('DB_APP_ROLE', 'techcare_app'),

    /* SEC-01. Ne désactiver que sur un poste de développement. */
    'require_admin_two_factor' => (bool) env('REQUIRE_ADMIN_TWO_FACTOR', true),

    /* CLI-02. */
    'media' => [
        'disk' => env('MEDIA_DISK', 'local'),
        'photo' => ['max_count' => 5, 'max_bytes' => 10 * 1024 * 1024],
        'video' => ['max_count' => 2, 'max_bytes' => 50 * 1024 * 1024],
        'antivirus' => env('ANTIVIRUS', 'clamav'),
        'clamav' => ['host' => env('CLAMAV_HOST', '127.0.0.1'), 'port' => env('CLAMAV_PORT', 3311)],
    ],

];
