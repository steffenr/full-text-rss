<?php

declare(strict_types=1);

namespace App\Http\Requests;

/**
 * The simple-mode endpoint is the feed request with four values forced, so it
 * reuses the same parser and only overrides the input before parsing.
 */
final readonly class ExtractRequest
{
    public function __construct(public FeedRequest $feed) {}

    /**
     * @param  array<array-key, mixed>  $input  raw query/body input (may contain list keys)
     */
    public static function fromArray(array $input): self
    {
        $input['format'] = 'json';
        $input['accept'] = 'html';
        $input['summary'] = '1';
        $input['lang'] = '2';

        return new self(FeedRequest::fromArray($input));
    }
}
