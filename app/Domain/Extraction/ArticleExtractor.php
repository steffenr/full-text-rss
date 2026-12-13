<?php

declare(strict_types=1);

namespace App\Domain\Extraction;

use App\Domain\Http\FetchedPage;
use App\Domain\SitePattern\SitePattern;

interface ArticleExtractor
{
    /**
     * Never throws for page content: an unusable page yields a failed result.
     */
    public function extract(FetchedPage $page, SitePattern $pattern, ExtractionOptions $options): ExtractionResult;
}
