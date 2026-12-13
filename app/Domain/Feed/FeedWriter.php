<?php

declare(strict_types=1);

namespace App\Domain\Feed;

interface FeedWriter
{
    public function write(Feed $feed): string;
}
