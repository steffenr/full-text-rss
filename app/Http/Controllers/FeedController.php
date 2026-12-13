<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SetsCacheHeaders;
use App\Http\Responses\PlainTextError;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Legacy feed endpoint. The full contract lands with the extraction pipeline;
 * for now it only reports a missing URL, which is the legacy behaviour too.
 */
final class FeedController extends Controller
{
    use SetsCacheHeaders;

    public function __invoke(Request $request): Response
    {
        $url = $request->input('url');

        if (! is_string($url) || trim($url) === '') {
            return PlainTextError::make('No URL supplied');
        }

        return PlainTextError::make('Not implemented yet', 501);
    }
}
