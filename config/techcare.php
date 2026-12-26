<?php

return [

    /* Rôle PostgreSQL utilisé par l'application, soumis à la Row Level Security. */
    'database_app_role' => env('DB_APP_ROLE', 'techcare_app'),

    /* SEC-01. Ne désactiver que sur un poste de développement. */
    // Affiché sur la page « Aide et support ». Vide : rien n'est proposé.
    'contact' => ['email' => env('SUPPORT_EMAIL'), 'phone' => env('SUPPORT_PHONE')],

    'require_admin_two_factor' => (bool) env('REQUIRE_ADMIN_TWO_FACTOR', false),

    /* Proxys dont on croit les en-têtes X-Forwarded-* : « * » si seul le proxy atteint l'application. */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /* NOT-01 et FIN-03 : prestataires externes. « log » et « fake » ne sont que des simulations. */
    'messaging' => ['driver' => env('MESSAGING_DRIVER', 'log')],
    'payments' => ['driver' => env('PAYMENT_DRIVER', 'fake'), 'secret' => env('PAYMENT_WEBHOOK_SECRET')],

    /* SAA-04 : à n'ouvrir qu'après la recette d'isolation et la validation des tarifs. */
    'signup' => ['enabled' => (bool) env('SIGNUP_ENABLED', false), 'trial_days' => (int) env('TRIAL_DAYS', 14)],

    /* CLI-02. */
    'media' => [
        'disk' => env('MEDIA_DISK', 'local'),
        'photo' => ['max_count' => 5, 'max_bytes' => 10 * 1024 * 1024],
        'video' => ['max_count' => 2, 'max_bytes' => 50 * 1024 * 1024],
        'antivirus' => env('ANTIVIRUS', 'clamav'),
        'clamav' => ['host' => env('CLAMAV_HOST', '127.0.0.1'), 'port' => env('CLAMAV_PORT', 3311)],
    ],

];
