<?php

declare(strict_types=1);

use App\Http\Controllers\ExtractController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Legacy HTTP contract
|--------------------------------------------------------------------------
|
| These paths are the drop-in surface: the same file names and parameter
| names the original served, plus the modern aliases. Both verbs are
| accepted because the original did.
|
*/

Route::get('/health', HealthController::class)->name('health');

Route::middleware('throttle:ftr-endpoints')->group(function (): void {
    Route::match(['get', 'post'], '/makefulltextfeed.php', FeedController::class)->name('feed.legacy');
    Route::match(['get', 'post'], '/feed', FeedController::class)->name('feed.modern');

    Route::match(['get', 'post'], '/extract.php', ExtractController::class)->name('extract.legacy');
    Route::match(['get', 'post'], '/extract', ExtractController::class)->name('extract.modern');
});
