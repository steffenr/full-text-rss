<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Cache\FeedCache;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class CacheController extends Controller
{
    public function index(): View
    {
        return view('admin.cache', [
            'store' => config()->string('cache.default'),
            'enabled' => config()->boolean('fulltext.cache.enabled'),
            'ttl' => config()->integer('fulltext.cache.ttl'),
        ]);
    }

    /**
     * `scope=feeds` invalidates generated feeds only; anything else clears the
     * whole cache store (feeds, parsed patterns, rate-limit counters).
     */
    public function clear(Request $request, FeedCache $feeds): RedirectResponse
    {
        if ($request->input('scope') === 'feeds') {
            $feeds->flush();

            return back()->with('status', 'Cached feeds cleared.');
        }

        Cache::flush();

        return back()->with('status', 'Cache store cleared.');
    }
}
