<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Article\ArticleMetadata;
use App\Domain\Url\Url;
use App\Domain\Url\UrlResolver;
use App\Infrastructure\Html\HtmlDocument;
use DateTimeImmutable;
use Exception;

/**
 * Page-level metadata in a fixed precedence order (spec §9.6):
 * title  JSON-LD → og → twitter → h1 → <title>
 * author JSON-LD → meta author → byline elements
 * date   JSON-LD → time[datetime] → meta
 * lang   html[lang] → meta content-language → og:locale
 */
final readonly class MetadataExtractor
{
    private const array OPEN_GRAPH = ['title', 'description', 'image', 'url', 'site_name', 'type'];

    private const array TWITTER = ['card', 'title', 'description', 'image', 'site', 'creator'];

    private const array ARTICLE_TYPES = [
        'article', 'newsarticle', 'blogposting', 'report', 'scholarlyarticle', 'techarticle',
        'reportagenewsarticle', 'analysisnewsarticle', 'opinionnewsarticle', 'liveblogposting', 'backgroundnewsarticle', 'reviewnewsarticle', 'socialmediaposting',
    ];

    private const array DATE_META = [
        'article:published_time', 'og:published_time', 'datepublished', 'date', 'dc.date',
        'dc.date.issued', 'dcterms.date', 'pubdate', 'publishdate', 'sailthru.date', 'parsely-pub-date',
    ];

    public function __construct(private UrlResolver $resolver = new UrlResolver) {}

    public function extract(HtmlDocument $doc, Url $url): ArticleMetadata
    {
        $jsonLd = $this->jsonLdArticle($doc);
        $openGraph = $this->metaMap($doc, 'og', self::OPEN_GRAPH, $url);
        $twitter = $this->metaMap($doc, 'twitter', self::TWITTER, $url);

        return new ArticleMetadata(
            title: $this->clean($jsonLd['headline'] ?? null)
                ?? $this->withoutSiteName($openGraph['og_title'])
                ?? $this->withoutSiteName($twitter['twitter_title'])
                ?? $doc->text('//h1')
                ?? $this->withoutSiteName($doc->text('//title')),
            author: $this->jsonLdAuthor($jsonLd['author'] ?? null)
                ?? $this->meta($doc, 'author')
                ?? $this->byline($doc),
            date: $this->date($this->clean($jsonLd['datePublished'] ?? null))
                ?? $this->date($doc->text('//time[@datetime][1]/@datetime'))
                ?? $this->metaDate($doc),
            language: $this->language($doc),
            canonicalUrl: $this->absolute($url, $doc->text('//link[@rel="canonical"][1]/@href')),
            openGraph: $openGraph,
            twitterCard: $twitter,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLdArticle(HtmlDocument $doc): array
    {
        $fallback = [];

        foreach ($doc->xpath('//script[@type="application/ld+json"]') as $script) {
            $decoded = json_decode(trim($script->textContent), true);

            if (! is_array($decoded)) {
                continue;
            }

            foreach ($this->jsonLdNodes($decoded) as $node) {
                if (! isset($node['headline']) && ! isset($node['author']) && ! isset($node['datePublished'])) {
                    continue;
                }

                if ($this->isArticleType($node['@type'] ?? null)) {
                    return $node;
                }

                if ($fallback === [] && isset($node['headline'])) {
                    $fallback = $node;
                }
            }
        }

        return $fallback;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function jsonLdNodes(array $data): array
    {
        $nodes = [];
        $candidates = array_is_list($data) ? $data : [$data];

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            if (isset($candidate['@graph']) && is_array($candidate['@graph'])) {
                array_push($nodes, ...$this->jsonLdNodes($candidate['@graph']));
            }

            /** @var array<string, mixed> $candidate */
            $nodes[] = $candidate;
        }

        return $nodes;
    }

    private function isArticleType(mixed $type): bool
    {
        return array_any((array) $type, fn ($name): bool => is_string($name) && in_array(strtolower($name), self::ARTICLE_TYPES, true));
    }

    private function jsonLdAuthor(mixed $author): ?string
    {
        if (is_string($author)) {
            return $this->clean($author);
        }

        if (! is_array($author)) {
            return null;
        }

        if (isset($author['name'])) {
            return $this->clean($author['name']);
        }

        $names = [];

        foreach ($author as $entry) {
            $name = $this->jsonLdAuthor($entry);

            if ($name !== null && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names === [] ? null : implode(', ', $names);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, ?string>
     */
    private function metaMap(HtmlDocument $doc, string $prefix, array $keys, Url $url): array
    {
        $map = [];

        foreach ($keys as $key) {
            $value = $this->meta($doc, $prefix.':'.$key);

            if ($key === 'image' || $key === 'url') {
                $value = $this->absolute($url, $value);
            }

            $map[$prefix.'_'.$key] = $value;
        }

        return $map;
    }

    private function meta(HtmlDocument $doc, string $name): ?string
    {
        $name = strtolower($name);
        $lower = 'translate(%s, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")';
        $expression = sprintf(
            '//meta[%s = "%s" or %s = "%s"][@content][1]/@content',
            sprintf($lower, '@property'),
            $name,
            sprintf($lower, '@name'),
            $name,
        );

        return $doc->text($expression);
    }

    private function byline(HtmlDocument $doc): ?string
    {
        $text = $doc->text('//*[@rel="author"] | //*[@itemprop="author"] | //*[contains(concat(" ", normalize-space(@class), " "), " byline ")]');

        if ($text === null) {
            return null;
        }

        return $this->clean((string) preg_replace('/^by\s+/iu', '', $text));
    }

    private function metaDate(HtmlDocument $doc): ?DateTimeImmutable
    {
        foreach (self::DATE_META as $name) {
            $date = $this->date($this->meta($doc, $name));

            if ($date instanceof DateTimeImmutable) {
                return $date;
            }
        }

        return null;
    }

    private function date(?string $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    private function language(HtmlDocument $doc): ?string
    {
        $language = $doc->text('/html/@lang')
            ?? $doc->text('//meta[translate(@http-equiv, "CONTENT-LANGUAGE", "content-language") = "content-language"][1]/@content')
            ?? $this->meta($doc, 'og:locale');

        return $language === null ? null : str_replace('_', '-', $language);
    }

    private function absolute(Url $base, ?string $reference): ?string
    {
        if ($reference === null) {
            return null;
        }

        $url = $this->resolver->resolve($base, $reference);

        return $url instanceof Url ? (string) $url : null;
    }

    /**
     * Page titles usually end in the site name ("Story | Site", "Story - Site").
     * The last segment is dropped when it is short (≤ 4 words) and more than
     * four words remain (the Readability rule: shorter remainders are usually
     * not the headline); anything else is kept as written.
     */
    private function withoutSiteName(?string $title): ?string
    {
        if ($title === null || preg_match('/^(.+)\s+(?:\||-|–|—|::|»|·)\s+([^|–—»·]+?)$/u', $title, $parts) !== 1) {
            return $title;
        }

        $words = static fn (string $text): int => count(preg_split('/\s+/u', trim($text)) ?: []);

        return $words($parts[2]) <= 4 && $words($parts[1]) > 4 ? trim($parts[1]) : $title;
    }

    private function clean(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $value));

        return $value === '' ? null : $value;
    }
}
