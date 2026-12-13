<?php

declare(strict_types=1);

use App\Http\Controllers\BuilderController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BuilderController::class, 'index'])->name('builder.index');
Route::get('/preview', [BuilderController::class, 'result'])->name('builder.result');
