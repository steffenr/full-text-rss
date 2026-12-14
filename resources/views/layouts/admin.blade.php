<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if ($theme) data-theme="{{ $theme }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Admin') · Full-Text RSS</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh font-sans">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-10 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2">Skip to content</a>
    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-5 py-3.5">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 font-semibold tracking-tight text-ink no-underline">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 text-accent" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 11a8 8 0 0 1 8 8M5 5a14 14 0 0 1 14 14"/><circle cx="6" cy="18" r="1.4" fill="currentColor" stroke="none"/></svg>
                Full-Text RSS <span class="font-normal text-ink-muted">Admin</span>
            </a>
            <div class="ml-auto flex flex-wrap items-center gap-x-5 gap-y-2">
            @if (session(config('admin.session_key')) === true)
                <nav aria-label="Admin" class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                    @foreach (array_filter(['admin.dashboard' => 'Diagnostics', 'admin.patterns.index' => 'Patterns', 'admin.cache.index' => 'Cache'], fn ($label, $name) => Route::has($name), ARRAY_FILTER_USE_BOTH) as $name => $label)
                        <a href="{{ route($name) }}" @if (request()->routeIs(Str::before($name, '.index').'*')) aria-current="page" @endif
                            class="text-ink-muted hover:text-ink aria-[current=page]:font-medium aria-[current=page]:text-ink">{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('builder.index') }}" class="text-ink-muted hover:text-ink">Builder</a>
                    <form method="post" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="text-ink-muted hover:text-ink">Log out</button>
                    </form>
                </nav>
            @endif
                <x-theme-toggle />
            </div>
        </div>
    </header>
    <main id="main" class="mx-auto grid max-w-6xl grid-cols-[minmax(0,1fr)] gap-8 px-5 py-8 sm:py-10">
        @if (session('status'))
            <p role="status" class="rounded-md border border-ok/30 bg-ok-soft px-4 py-3 text-sm font-medium text-ok">{{ session('status') }}</p>
        @endif
        @yield('content')
    </main>
    <x-app-footer />
</body>
</html>
