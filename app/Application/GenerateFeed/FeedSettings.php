<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

/**
 * The fulltext configuration as the use case needs it. Tri-state settings are
 * null for "user" (the request decides) or a forced true/false.
 */
final readonly class FeedSettings
{
    public function __construct(
        public int $maxEntries = 10,
        public int $maxEntriesWithKey = 10,
        public int $hardMaxEntries = 50,
        public ?bool $content = null,
        public ?bool $summary = null,
        public ?int $detectLanguage = null,
        public ?bool $xssFilter = null,
        public ?bool $excludeOnFail = null,
        public ?bool $favourEffectiveUrl = null,
        public ?bool $favourFeedTitles = null,
        public bool $keepEnclosures = true,
        public bool $removeNativeAds = false,
        public bool $allowParserOverride = true,
        public bool $allowProxyOverride = true,
        public string $messagePrepend = '',
        public string $messageAppend = '',
        public string $errorMessage = '[unable to retrieve full-text content]',
        public bool $cacheEnabled = false,
        public int $cacheTtl = 600,
        public float $requestBudget = 120.0,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config  the `fulltext` config array, plus `request_budget` (seconds) from `security`
     */
    public static function fromConfig(array $config): self
    {
        $language = $config['detect_language'] ?? null;
        $cache = is_array($config['cache'] ?? null) ? $config['cache'] : [];
        $ttl = $cache['ttl'] ?? null;

        return new self(
            maxEntries: self::int($config['max_entries'] ?? null, 10),
            maxEntriesWithKey: self::int($config['max_entries_with_key'] ?? null, 10),
            hardMaxEntries: self::int($config['hard_max_entries'] ?? null, 50),
            content: self::triState($config['content'] ?? null),
            summary: self::triState($config['summary'] ?? null),
            detectLanguage: is_numeric($language) && (int) $language >= 0 && (int) $language <= 3 ? (int) $language : null,
            xssFilter: self::triState($config['xss_filter'] ?? null),
            excludeOnFail: self::triState($config['exclude_items_on_fail'] ?? null),
            favourEffectiveUrl: self::triState($config['favour_effective_url'] ?? null),
            favourFeedTitles: self::triState($config['favour_feed_titles'] ?? null),
            keepEnclosures: self::triState($config['keep_enclosures'] ?? null) ?? true,
            removeNativeAds: self::triState($config['remove_native_ads'] ?? null) ?? false,
            allowParserOverride: self::triState($config['allow_parser_override'] ?? null) ?? true,
            allowProxyOverride: self::triState($config['allow_proxy_override'] ?? null) ?? true,
            messagePrepend: self::string($config['message_prepend'] ?? null, ''),
            messageAppend: self::string($config['message_append'] ?? null, ''),
            errorMessage: self::string($config['error_message'] ?? null, '[unable to retrieve full-text content]'),
            cacheEnabled: self::triState($cache['enabled'] ?? null) ?? false,
            cacheTtl: is_numeric($ttl) ? max(0, (int) $ttl) : 600,
            requestBudget: is_numeric($config['request_budget'] ?? null) ? max(0.0, (float) $config['request_budget']) : 120.0,
        );
    }

    /**
     * Tier limit clamped by the hard cap.
     */
    public function maxItems(int $requested, bool $validKey): int
    {
        return max(1, min($requested, $validKey ? $this->maxEntriesWithKey : $this->maxEntries, $this->hardMaxEntries));
    }

    private static function triState(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (! is_string($value)) {
            return null;
        }

        return match (mb_strtolower(trim($value))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => null,
        };
    }

    private static function int(mixed $value, int $default): int
    {
        return is_numeric($value) ? max(1, (int) $value) : $default;
    }

    private static function string(mixed $value, string $default): string
    {
        return is_string($value) ? $value : $default;
    }
}
