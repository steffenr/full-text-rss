<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\Response;

final class PlainTextError
{
    public static function make(string $message, int $status = 400): Response
    {
        return new Response($message, $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
