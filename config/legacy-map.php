<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Legacy option map
|--------------------------------------------------------------------------
|
| How `ftr:import-legacy-config` translates `$options->name` assignments
| from a legacy custom_config.php. `type` validates and converts the value:
| bool, int, string, tristate (true/false/"user"), mode (kept as written),
| minutes (converted to seconds), list (array values), array (keys kept;
| api_keys indexes are part of hashed feed URLs) or credentials
| (username + password, written as FTR_ADMIN_USERNAME and a password hash).
|
*/

return [
    'enabled' => ['type' => 'bool', 'env' => 'FTR_ENABLED', 'config' => 'fulltext.enabled'],
    'debug' => ['type' => 'mode', 'env' => 'FTR_DEBUG', 'config' => 'fulltext.debug'],
    'default_entries' => ['type' => 'int', 'env' => 'FTR_DEFAULT_ENTRIES', 'config' => 'fulltext.default_entries'],
    'max_entries' => ['type' => 'int', 'env' => 'FTR_MAX_ENTRIES', 'config' => 'fulltext.max_entries'],
    'default_entries_with_key' => ['type' => 'int', 'env' => 'FTR_DEFAULT_ENTRIES_WITH_KEY', 'config' => 'fulltext.default_entries_with_key'],
    'max_entries_with_key' => ['type' => 'int', 'env' => 'FTR_MAX_ENTRIES_WITH_KEY', 'config' => 'fulltext.max_entries_with_key'],
    'content' => ['type' => 'tristate', 'env' => 'FTR_CONTENT', 'config' => 'fulltext.content'],
    'summary' => ['type' => 'tristate', 'env' => 'FTR_SUMMARY', 'config' => 'fulltext.summary'],
    'links' => ['type' => 'string', 'env' => 'FTR_LINKS', 'config' => 'fulltext.links'],
    'detect_language' => ['type' => 'mode', 'env' => 'FTR_DETECT_LANGUAGE', 'config' => 'fulltext.detect_language'],
    'xss_filter' => ['type' => 'tristate', 'env' => 'FTR_XSS_FILTER', 'config' => 'fulltext.xss_filter'],
    'exclude_items_on_fail' => ['type' => 'tristate', 'env' => 'FTR_EXCLUDE_ON_FAIL', 'config' => 'fulltext.exclude_items_on_fail'],
    'favour_effective_url' => ['type' => 'tristate', 'env' => 'FTR_FAVOUR_EFFECTIVE_URL', 'config' => 'fulltext.favour_effective_url'],
    'favour_feed_titles' => ['type' => 'tristate', 'env' => 'FTR_FAVOUR_FEED_TITLES', 'config' => 'fulltext.favour_feed_titles'],
    'keep_enclosures' => ['type' => 'bool', 'env' => 'FTR_KEEP_ENCLOSURES', 'config' => 'fulltext.keep_enclosures'],
    'remove_native_ads' => ['type' => 'bool', 'env' => 'FTR_REMOVE_NATIVE_ADS', 'config' => 'fulltext.remove_native_ads'],
    'user_submitted_config' => ['type' => 'bool', 'env' => 'FTR_USER_SUBMITTED_CONFIG', 'config' => 'fulltext.user_submitted_config'],
    'message_to_prepend' => ['type' => 'string', 'env' => 'FTR_MESSAGE_PREPEND', 'config' => 'fulltext.message_prepend'],
    'message_to_append' => ['type' => 'string', 'env' => 'FTR_MESSAGE_APPEND', 'config' => 'fulltext.message_append'],
    'error_message' => ['type' => 'string', 'env' => 'FTR_ERROR_MESSAGE', 'config' => 'fulltext.error_message'],
    'cache' => ['type' => 'bool', 'env' => 'FTR_CACHE_ENABLED', 'config' => 'fulltext.cache.enabled'],
    'cache_time' => ['type' => 'minutes', 'env' => 'FTR_CACHE_TTL', 'config' => 'fulltext.cache.ttl'],
    'allowed_urls' => ['type' => 'list', 'config' => 'fulltext.allowed_urls'],
    'blocked_urls' => ['type' => 'list', 'config' => 'fulltext.blocked_urls'],
    'blocked_message' => ['type' => 'string', 'env' => 'FTR_BLOCKED_MESSAGE', 'config' => 'fulltext.blocked_message'],
    'key_required' => ['type' => 'bool', 'env' => 'FTR_KEY_REQUIRED', 'config' => 'fulltext.key_required'],
    'api_keys' => ['type' => 'array', 'config' => 'fulltext.api_keys'],
    'proxy_servers' => ['type' => 'array', 'config' => 'fulltext.proxies'],
    'cors' => ['type' => 'bool', 'env' => 'FTR_CORS', 'config' => 'fulltext.cors'],
    'admin_credentials' => ['type' => 'credentials'],
];
