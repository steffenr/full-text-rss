<?php

declare(strict_types=1);

namespace App\Domain\Feed;

use App\Domain\Http\FetchedPage;

interface FeedReader
{
    /**
     * @throws FeedParseFailed when the body is not a readable RSS, Atom or RDF feed
     */
    public function read(FetchedPage $page): ParsedFeed;
}
