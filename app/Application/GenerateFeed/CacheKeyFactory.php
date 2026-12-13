<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Http\Requests\FeedRequest;

/**
 * Feed cache key: sha256 over every request input that changes the generated
 * feed, in a fixed order. Output-only inputs (format, callback, debug) and
 * the key's value are excluded; only the key tier counts.
 */
final class CacheKeyFactory
{
    private const string VERSION = 'v1';

    public function from(FeedRequest $request, bool $validKey): string
    {
        $inputs = [
            'version' => self::VERSION,
            'url' => $request->url,
            'tier' => $validKey ? 'key' : 'public',
            'max' => $request->max,
            'links' => $request->links->value,
            'images' => $request->images,
            'content' => $request->content,
            'summary' => $request->summary,
            'exc' => $request->excludeOnFail,
            'lang' => $request->language,
            'xss' => $request->xss,
            'parser' => $request->parser?->value,
            'proxy' => $request->proxy,
            'effective_url' => $request->useEffectiveUrl,
            'extracted_title' => $request->useExtractedTitle,
            'siteconfig' => $request->siteConfig,
            'accept' => $request->accept->value,
            'inputhtml' => $request->inputHtml === null ? null : hash('sha256', $request->inputHtml),
        ];

        return hash('sha256', (string) json_encode($inputs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
