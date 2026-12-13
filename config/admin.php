<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Admin access
    |--------------------------------------------------------------------------
    |
    | Set FTR_ADMIN_PASSWORD_HASH (output of `php artisan tinker --execute
    | 'echo Hash::make("...");'`). The plaintext fallback exists for local
    | development only and is reported as a warning whenever it is used.
    |
    */

    'username' => (string) env('FTR_ADMIN_USERNAME', 'admin'),
    'password_hash' => env('FTR_ADMIN_PASSWORD_HASH'),
    'password' => env('FTR_ADMIN_PASSWORD'),

    'session_key' => 'ftr_admin',

    'throttle' => [
        'attempts' => 5,
        'decay_seconds' => 60,
    ],

];
