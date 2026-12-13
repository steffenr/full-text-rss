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
        // Pinned to a reviewed commit so a compromised upstream branch cannot change patterns unseen.
        // Bump the commit to take newer patterns, or set FTR_UPSTREAM_ARCHIVE to follow `master`.
        'https://github.com/fivefilters/ftr-site-config/archive/4bfbd09d3c25dc91510865c2feee83d6e7e80221.zip',
    ),

];
