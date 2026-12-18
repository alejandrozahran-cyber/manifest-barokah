<?php

/*
|--------------------------------------------------------------------------
| CORS API Barokah Manifest
|--------------------------------------------------------------------------
| Aplikasi Flutter native tidak memakai CORS. Origin browser dibatasi
| ke domain manifest sendiri + localhost untuk pengembangan, BUKAN '*',
| supaya situs lain tidak bisa memanggil API dari browser pengunjung.
*/

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_origins' => [
        'https://manifest.barokahevent.com',
        'http://localhost:8000',
        'http://127.0.0.1:8000',
        'http://localhost:5173',
        'http://127.0.0.1:5173',
    ],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'X-Requested-With', 'Idempotency-Key'],
    'exposed_headers' => ['Idempotent-Replay', 'Retry-After'],
    'max_age' => 86400,
    'supports_credentials' => false,
];
