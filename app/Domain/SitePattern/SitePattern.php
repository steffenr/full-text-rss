<?php

declare(strict_types=1);

namespace App\Domain\SitePattern;

use App\Domain\Extraction\ParserName;

/**
 * Extraction rules for a site. Lists hold XPath expressions (or literal
 * strings for strip_id_or_class/strip_image_src/find/replace) tried in order;
 * nullable scalars mean "not set here, inherit".
 */
final readonly class SitePattern
{
    /**
     * @param  list<string>  $title
     * @param  list<string>  $body
     * @param  list<string>  $author
     * @param  list<string>  $date
     * @param  list<string>  $strip
     * @param  list<string>  $stripIdOrClass
     * @param  list<string>  $stripImageSrc
     * @param  list<string>  $nativeAdClue
     * @param  array<string, string>  $httpHeader
     * @param  list<string>  $singlePageLink
     * @param  list<string>  $nextPageLink
     * @param  list<string>  $singlePageLinkInFeed
     * @param  array<string, string>  $ifPageContains  link XPath => condition XPath
     * @param  list<string>  $findString  paired by index with $replaceString
     * @param  list<string>  $replaceString
     * @param  list<string>  $testUrl
     * @param  list<string>  $testContains
     */
    public function __construct(
        public array $title = [],
        public array $body = [],
        public array $author = [],
        public array $date = [],
        public array $strip = [],
        public array $stripIdOrClass = [],
        public array $stripImageSrc = [],
        public array $nativeAdClue = [],
        public array $httpHeader = [],
        public ?bool $tidy = null,
        public ?bool $prune = null,
        public ?bool $autodetectOnFailure = null,
        public array $singlePageLink = [],
        public array $nextPageLink = [],
        public array $singlePageLinkInFeed = [],
        public array $ifPageContains = [],
        public array $findString = [],
        public array $replaceString = [],
        public ?bool $insertDetectedImage = null,
        public ?ParserName $parser = null,
        public array $testUrl = [],
        public array $testContains = [],
    ) {}

    public static function empty(): self
    {
        return new self;
    }

    /**
     * Combine with a lower-priority pattern: lists are concatenated with this
     * pattern's entries first (duplicates dropped), scalars keep the first
     * non-null value, keyed maps keep this pattern's entry per key.
     */
    public function merge(self $other): self
    {
        [$find, $replace] = self::mergePairs(
            $this->findString,
            $this->replaceString,
            $other->findString,
            $other->replaceString,
        );

        return new self(
            title: self::mergeList($this->title, $other->title),
            body: self::mergeList($this->body, $other->body),
            author: self::mergeList($this->author, $other->author),
            date: self::mergeList($this->date, $other->date),
            strip: self::mergeList($this->strip, $other->strip),
            stripIdOrClass: self::mergeList($this->stripIdOrClass, $other->stripIdOrClass),
            stripImageSrc: self::mergeList($this->stripImageSrc, $other->stripImageSrc),
            nativeAdClue: self::mergeList($this->nativeAdClue, $other->nativeAdClue),
            httpHeader: $this->httpHeader + $other->httpHeader,
            tidy: $this->tidy ?? $other->tidy,
            prune: $this->prune ?? $other->prune,
            autodetectOnFailure: $this->autodetectOnFailure ?? $other->autodetectOnFailure,
            singlePageLink: self::mergeList($this->singlePageLink, $other->singlePageLink),
            nextPageLink: self::mergeList($this->nextPageLink, $other->nextPageLink),
            singlePageLinkInFeed: self::mergeList($this->singlePageLinkInFeed, $other->singlePageLinkInFeed),
            ifPageContains: $this->ifPageContains + $other->ifPageContains,
            findString: $find,
            replaceString: $replace,
            insertDetectedImage: $this->insertDetectedImage ?? $other->insertDetectedImage,
            parser: $this->parser ?? $other->parser,
            testUrl: self::mergeList($this->testUrl, $other->testUrl),
            testContains: self::mergeList($this->testContains, $other->testContains),
        );
    }

    public function allowsAutodetect(): bool
    {
        return $this->autodetectOnFailure ?? true;
    }

    public function isEmpty(): bool
    {
        return array_all(get_object_vars($this), fn ($value): bool => ! ($value !== [] && $value !== null));
    }

    /**
     * @param  list<string>  $first
     * @param  list<string>  $second
     * @return list<string>
     */
    private static function mergeList(array $first, array $second): array
    {
        return array_values(array_unique([...$first, ...$second]));
    }

    /**
     * @param  list<string>  $firstFind
     * @param  list<string>  $firstReplace
     * @param  list<string>  $secondFind
     * @param  list<string>  $secondReplace
     * @return array{list<string>, list<string>}
     */
    private static function mergePairs(array $firstFind, array $firstReplace, array $secondFind, array $secondReplace): array
    {
        $find = [];
        $replace = [];
        $seen = [];

        foreach ([[$firstFind, $firstReplace], [$secondFind, $secondReplace]] as [$finds, $replaces]) {
            foreach ($finds as $index => $needle) {
                $replacement = $replaces[$index] ?? null;

                if ($replacement === null) {
                    continue;
                }

                $key = $needle."\0".$replacement;

                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $find[] = $needle;
                $replace[] = $replacement;
            }
        }

        return [$find, $replace];
    }
}
