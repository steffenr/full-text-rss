<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CacheController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\PatternController;
use App\Http\Controllers\Admin\PatternImportController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

Route::middleware(EnsureAdmin::class)->group(function (): void {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/cache', [CacheController::class, 'index'])->name('cache.index');
    Route::post('/cache/clear', [CacheController::class, 'clear'])->name('cache.clear');

    Route::get('/patterns', [PatternController::class, 'index'])->name('patterns.index');
    Route::get('/patterns/new', [PatternController::class, 'create'])->name('patterns.create');
    Route::get('/patterns/import', [PatternImportController::class, 'index'])->name('patterns.import');
    Route::post('/patterns/import/preview', [PatternImportController::class, 'preview'])->name('patterns.import.preview');
    Route::post('/patterns/import/apply', [PatternImportController::class, 'apply'])->name('patterns.import.apply');

    Route::where(['host' => '(?:\*\.|\.)?[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*'])->group(function (): void {
        Route::get('/patterns/{host}/edit', [PatternController::class, 'edit'])->name('patterns.edit');
        Route::put('/patterns/{host}', [PatternController::class, 'update'])->name('patterns.update');
        Route::delete('/patterns/{host}', [PatternController::class, 'destroy'])->name('patterns.destroy');
        Route::get('/patterns/{host}/test', [PatternController::class, 'test'])->name('patterns.test');
        Route::post('/patterns/{host}/test', [PatternController::class, 'run'])->name('patterns.run');
    });
});
