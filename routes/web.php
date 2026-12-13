<?php

declare(strict_types=1);

use App\Http\Controllers\BuilderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BuilderController::class, 'index'])->name('builder.index');
Route::get('/preview', [BuilderController::class, 'result'])->middleware('throttle:ftr-endpoints')->name('builder.result');
Route::view('/help', 'help')->name('help');
