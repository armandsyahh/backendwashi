<?php

return [
    // Minimal 32 karakter acak. Buat dengan: php artisan jwt:secret
    'secret' => env('JWT_SECRET'),
    'cookie' => env('JWT_COOKIE', 'washi_token'),
    // Masa berlaku token (menit).
    'ttl' => (int) env('JWT_TTL', 60 * 12),
    'remember_ttl' => (int) env('JWT_REMEMBER_TTL', 60 * 24 * 30),
    // Wajib true di produksi (HTTPS).
    'secure' => (bool) env('JWT_COOKIE_SECURE', env('APP_ENV') === 'production'),
];
