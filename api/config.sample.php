<?php

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'theproje_aisth',
        'username' => 'theproje_aisth',
        'password' => 'CHANGE_THIS_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    'timezone' => 'Asia/Bangkok',
    'debug' => false,

    'cors_allowed_origins' => [
        'https://aisth.pp.ua',
        'https://www.aisth.pp.ua',
        'https://test.aisth.pp.ua',
        'https://theprojecthouseth.com',
        'https://www.theprojecthouseth.com',
        'http://localhost',
        'http://127.0.0.1',
    ],

    'session_ttl_days' => 14,

    // Records older than this are excluded from active history and can be archived
    // by calling cleanupExpiredRecords with cleanup_secret.
    'active_history_days' => 45,
    'archive_on_cleanup' => true,
    'cleanup_secret' => 'CHANGE_THIS_LONG_RANDOM_SECRET',
];
