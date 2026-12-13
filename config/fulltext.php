<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Service
    |--------------------------------------------------------------------------
    |
    | Turning this off makes both the legacy and the modern endpoints answer
    | with the disabled message instead of extracting anything.
    |
    */

    'enabled' => (bool) env('FTR_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Entry limits
    |--------------------------------------------------------------------------
    |
    | The "with key" tier applies when a valid API key was supplied. The hard
    | cap clamps every request no matter which tier or parameter was used.
    |
    */

    'default_entries' => (int) env('FTR_DEFAULT_ENTRIES', 5),
    'max_entries' => (int) env('FTR_MAX_ENTRIES', 10),
    'default_entries_with_key' => (int) env('FTR_DEFAULT_ENTRIES_WITH_KEY', 5),
    'max_entries_with_key' => (int) env('FTR_MAX_ENTRIES_WITH_KEY', 10),
    'hard_max_entries' => 50,

    /*
    |--------------------------------------------------------------------------
    | Content defaults
    |--------------------------------------------------------------------------
    |
    | "user" means the caller decides per request; true/false force the
    | behaviour for everyone.
    |
    */

    'content' => env('FTR_CONTENT', 'user'),
    'summary' => env('FTR_SUMMARY', 'user'),
    'links' => env('FTR_LINKS', 'preserve'),
    'images' => (bool) env('FTR_IMAGES', true),
    'detect_language' => env('FTR_DETECT_LANGUAGE', 'user'),
    'xss_filter' => env('FTR_XSS_FILTER', 'user'),
    'exclude_items_on_fail' => env('FTR_EXCLUDE_ON_FAIL', 'user'),
    'favour_effective_url' => env('FTR_FAVOUR_EFFECTIVE_URL', 'user'),
    'favour_feed_titles' => env('FTR_FAVOUR_FEED_TITLES', 'user'),
    'keep_enclosures' => (bool) env('FTR_KEEP_ENCLOSURES', true),
    'remove_native_ads' => (bool) env('FTR_REMOVE_NATIVE_ADS', false),
    'user_submitted_config' => (bool) env('FTR_USER_SUBMITTED_CONFIG', false),

    /*
    |--------------------------------------------------------------------------
    | Messages
    |--------------------------------------------------------------------------
    */

    'message_prepend' => (string) env('FTR_MESSAGE_PREPEND', ''),
    'message_append' => (string) env('FTR_MESSAGE_APPEND', ''),
    'error_message' => (string) env('FTR_ERROR_MESSAGE', '[unable to retrieve full-text content]'),

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */

    'cache' => [
        'enabled' => (bool) env('FTR_CACHE_ENABLED', false),
        'ttl' => (int) env('FTR_CACHE_TTL', 600),
    ],

    /*
    |--------------------------------------------------------------------------
    | Access control
    |--------------------------------------------------------------------------
    */

    'allowed_urls' => [],
    'blocked_urls' => [],
    'blocked_message' => (string) env('FTR_BLOCKED_MESSAGE', '<strong>URL blocked</strong>'),
    'key_required' => (bool) env('FTR_KEY_REQUIRED', false),
    'api_keys' => [],
    'cors' => (bool) env('FTR_CORS', false),
    'rate_limit' => (int) env('FTR_RATE_LIMIT', 60),

    /*
    |--------------------------------------------------------------------------
    | Transport and parsing
    |--------------------------------------------------------------------------
    */

    'parsers' => ['libxml', 'html5php'],
    'allow_parser_override' => true,
    'proxies' => [],
    'proxy' => (bool) env('FTR_PROXY', true),
    'allow_proxy_override' => true,

    /*
    |--------------------------------------------------------------------------
    | Diagnostics
    |--------------------------------------------------------------------------
    */

    'debug' => env('FTR_DEBUG', 'user'),
    'fingerprints' => [],
    'timezone' => (string) env('FTR_TIMEZONE', 'UTC'),

];
