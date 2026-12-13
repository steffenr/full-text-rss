<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Outbound request policy
    |--------------------------------------------------------------------------
    |
    | The fetcher resolves every host itself, rejects reserved and private
    | ranges (unless explicitly allowed for a trusted deployment), and pins
    | the resolved address so a second DNS answer cannot redirect the socket.
    |
    */

    'allow_private_networks' => (bool) env('FTR_ALLOW_PRIVATE_NETWORKS', false),
    'allowed_ports' => [80, 443],
    'max_redirects' => 5,
    'connect_timeout' => 5,
    'timeout' => 20,
    'max_bytes' => 10 * 1024 * 1024,
    'max_pages' => 3,
    'concurrency' => 6,
    'user_agent' => (string) env('FTR_USER_AGENT', 'Mozilla/5.0 (compatible; FullTextRSS/4.0)'),

    /*
    |--------------------------------------------------------------------------
    | Request budget
    |--------------------------------------------------------------------------
    |
    | Seconds of wall clock a single feed request may spend on extraction
    | before it stops fetching further items.
    |
    */

    'request_budget' => 120,

];
