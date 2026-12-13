<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Site pattern directories
    |--------------------------------------------------------------------------
    |
    | "standard" holds imported upstream patterns; "custom" holds local edits
    | and always wins. Both may point at an existing legacy installation so a
    | migration does not require copying files.
    |
    */

    'standard_path' => (string) env('FTR_STANDARD_PATTERNS_PATH', base_path('site_config/standard')),
    'custom_path' => (string) env('FTR_CUSTOM_PATTERNS_PATH', base_path('site_config/custom')),

    /*
    |--------------------------------------------------------------------------
    | Upstream import
    |--------------------------------------------------------------------------
    */

    'upstream_archive' => (string) env(
        'FTR_UPSTREAM_ARCHIVE',
        'https://github.com/fivefilters/ftr-site-config/archive/refs/heads/master.zip',
    ),

];
