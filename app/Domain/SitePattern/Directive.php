<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

/**
 * Every directive a site-pattern file may contain (spec §7.6).
 */
enum Directive: string
{
    case Title = 'title';
    case Body = 'body';
    case Author = 'author';
    case Date = 'date';
    case Strip = 'strip';
    case StripIdOrClass = 'strip_id_or_class';
    case StripImageSrc = 'strip_image_src';
    case NativeAdClue = 'native_ad_clue';
    case HttpHeader = 'http_header';
    case Parser = 'parser';
    case Tidy = 'tidy';
    case Prune = 'prune';
    case AutodetectOnFailure = 'autodetect_on_failure';
    case SinglePageLink = 'single_page_link';
    case NextPageLink = 'next_page_link';
    case SinglePageLinkInFeed = 'single_page_link_in_feed';
    case IfPageContains = 'if_page_contains';
    case FindString = 'find_string';
    case ReplaceString = 'replace_string';
    case InsertDetectedImage = 'insert_detected_image';
    case TestUrl = 'test_url';
    case TestContains = 'test_contains';

    public function isBoolean(): bool
    {
        return in_array($this, [self::Tidy, self::Prune, self::AutodetectOnFailure, self::InsertDetectedImage], true);
    }

    public function isXPath(): bool
    {
        return in_array($this, [
            self::Title,
            self::Body,
            self::Author,
            self::Date,
            self::Strip,
            self::NativeAdClue,
            self::SinglePageLink,
            self::NextPageLink,
            self::SinglePageLinkInFeed,
            self::IfPageContains,
        ], true);
    }

    public function isLink(): bool
    {
        return in_array($this, [self::SinglePageLink, self::NextPageLink, self::SinglePageLinkInFeed], true);
    }

    /**
     * Legacy boolean spelling: yes/no, true/false, 1/0. Anything else is unset.
     */
    public static function booleanValue(string $value): ?bool
    {
        return match (strtolower(trim($value))) {
            'yes', 'true', '1' => true,
            'no', 'false', '0' => false,
            default => null,
        };
    }
}
