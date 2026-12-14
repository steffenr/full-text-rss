<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($theme) data-theme="{{ $theme }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@hasSection('title')@yield('title') · @endif Full-Text RSS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh font-sans">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2">Skip to content</a>
    <header class="sticky top-0 z-20 border-b border-line bg-surface/80 backdrop-blur-md backdrop-saturate-150">
        <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-5 max-sm:gap-2">
            <a href="{{ route('builder.index') }}" class="flex shrink-0 items-center gap-2.5 font-semibold tracking-tight text-ink no-underline">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 text-accent" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14"/><circle cx="6" cy="18" r="1.4" fill="currentColor" stroke="none"/></svg>
                Full-Text RSS
            </a>
            <nav aria-label="Main" class="ml-auto flex items-center gap-1 max-sm:gap-0">
                <a href="{{ route('builder.index') }}" class="nav-link" @if (request()->routeIs('builder.*')) aria-current="page" @endif>Builder</a>
                <a href="{{ route('help') }}" class="nav-link" @if (request()->routeIs('help')) aria-current="page" @endif>Help</a>
                <a href="{{ route('health') }}" class="nav-link">Status</a>
                <a href="https://buymeacoffee.com/steffenr" target="_blank" rel="noopener noreferrer" class="nav-icon" title="Buy me a coffee" aria-label="Buy me a coffee (opens in a new tab)">
                    <svg aria-hidden="true" viewBox="0 0 32 32"><path fill="currentColor" d="M9.197 0l-1.619 3.735h-2.407v3.359h0.921l0.943 5.975h-1.473l1.948 10.973 1.249-0.015 1.256 7.973h11.891l0.083-0.531 1.172-7.443 1.188 0.015 1.943-10.973h-1.407l0.937-5.975h1.011v-3.359h-2.557l-1.625-3.735zM9.901 1.073h12.057l1.025 2.375h-14.115zM6.235 4.803h19.525v1.228h-19.525zM6.839 14.136h18.183l-1.568 8.823-7.536-0.079-7.511 0.079z"/></svg>
                </a>
                <x-theme-toggle class="ml-1" />
            </nav>
        </div>
    </header>
    <main id="main" class="mx-auto max-w-6xl px-5 py-8 sm:py-10">
        @yield('content')
    </main>
    <x-app-footer />
</body>
</html>
