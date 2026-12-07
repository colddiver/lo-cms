<?php
use function Cake\Core\env;

/*
 * Local overrides. Copy to config/app_local.php for development; in a
 * container everything comes from the environment instead (see .env.example).
 * Database: SQLite in DATA_DIR unless DATABASE_URL is set (config/app.php).
 */
return [
    'debug' => filter_var(env('DEBUG', true), FILTER_VALIDATE_BOOLEAN),

    'Security' => [
        'salt' => env('SECURITY_SALT', '__SALT__'),
    ],

    'EmailTransport' => [
        'default' => [
            'url' => env('EMAIL_TRANSPORT_DEFAULT_URL', null),
        ],
    ],
];
