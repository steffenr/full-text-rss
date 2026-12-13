<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Http\Requests\FeedRequest;

final readonly class GenerateFeedCommand
{
    /**
     * @param  string  $selfUrl  the feed's own URL (atom:link rel=self), key already hashed
     */
    public function __construct(
        public FeedRequest $request,
        public string $selfUrl,
    ) {}
}
