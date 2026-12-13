<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\PlainTextError;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Legacy simple-mode endpoint. It forces HTML input and returns the flat JSON
 * payload once the extraction pipeline exists.
 */
final class ExtractController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $url = $request->input('url');
        $inputHtml = $request->input('inputhtml');

        if ((! is_string($url) || trim($url) === '') && (! is_string($inputHtml) || $inputHtml === '')) {
            return PlainTextError::make('No URL supplied');
        }

        return PlainTextError::make('Not implemented yet', 501);
    }
}
