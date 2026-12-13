<?php

declare(strict_types=1);

/*
 * Layer rules from the design (spec §8). Final classes and strict types are
 * enforced by Pint (`final_class`, `declare_strict_types`).
 */

arch('the domain stays framework-free')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'App\Http', 'App\Application']);

arch('the application layer reads no framework config or facades')
    ->expect('App\Application')
    ->not->toUse(['Illuminate\Support\Facades', 'config', 'env', 'App\Http\Controllers']);
