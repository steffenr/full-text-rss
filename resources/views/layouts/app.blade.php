<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@hasSection('title')@yield('title') · @endif Full-Text RSS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh font-sans">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2">Skip to content</a>
    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-3.5">
            <a href="{{ route('builder.index') }}" class="flex items-center gap-2.5 font-semibold tracking-tight text-ink no-underline">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 text-accent" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14"/><circle cx="6" cy="18" r="1.4" fill="currentColor" stroke="none"/></svg>
                Full-Text RSS
            </a>
            <nav aria-label="Endpoints" class="flex gap-5 text-sm text-ink-muted">
                <a href="{{ route('builder.index') }}" class="hover:text-ink">Builder</a>
                <a href="{{ route('health') }}" class="hover:text-ink">Status</a>
            </nav>
        </div>
    </header>
    <main id="main" class="mx-auto max-w-6xl px-5 py-8 sm:py-10">
        @yield('content')
    </main>
</body>
</html>
