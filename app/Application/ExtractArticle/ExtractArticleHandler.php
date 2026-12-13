<?php

declare(strict_types=1);

namespace App\Application\ExtractArticle;

use App\Application\GenerateFeed\GenerateFeedCommand;
use App\Application\GenerateFeed\GenerateFeedHandler;
use App\Application\GenerateFeed\GenerateFeedResult;
use App\Http\Requests\ExtractRequest;

/**
 * Simple mode: the feed use case with html input forced, rendered by the
 * caller as one flat JSON object.
 */
final readonly class ExtractArticleHandler
{
    public function __construct(private GenerateFeedHandler $feeds) {}

    public function handle(ExtractRequest $request, string $selfUrl, bool $validKey = false): GenerateFeedResult
    {
        return $this->feeds->handle(new GenerateFeedCommand($request->feed, $selfUrl), $validKey);
    }
}
