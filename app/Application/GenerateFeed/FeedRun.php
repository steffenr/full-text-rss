<?php

declare(strict_types=1);

namespace App\Application\GenerateFeed;

use App\Domain\Feed\Feed;
use App\Http\Requests\FeedRequest;

/**
 * Mutable state of one handler invocation: debug lines and failures.
 *
 * @internal
 */
final class FeedRun
{
    public readonly FeedRequest $request;

    /**
     * @var list<string>
     */
    public array $debug = [];

    /**
     * Items that produced full text; only runs with at least one are cached.
     */
    public int $succeeded = 0;

    /**
     * @var list<ItemFailure>
     */
    private array $failures = [];

    public function __construct(
        public readonly GenerateFeedCommand $command,
        public readonly bool $validKey,
        public readonly FeedPolicy $policy,
    ) {
        $this->request = $command->request;
    }

    public function fail(ItemFailure $failure): void
    {
        $this->failures[] = $failure;
        $this->debug[] = 'failed '.$failure->describe();
    }

    public function result(Feed $feed): GenerateFeedResult
    {
        return new GenerateFeedResult($feed, $this->debug, $this->failures, $this->failures !== []);
    }
}
