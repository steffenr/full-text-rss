<?php

declare(strict_types=1);

namespace App\Domain\Http;

use App\Domain\Url\Url;

interface Fetcher
{
    public function fetch(Url $url, FetchOptions $options = new FetchOptions): FetchedPage|FetchFailure;

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, Url>  $urls
     * @return array<TKey, FetchedPage|FetchFailure> in input order
     */
    public function fetchMany(array $urls, FetchOptions $options = new FetchOptions): array;
}
