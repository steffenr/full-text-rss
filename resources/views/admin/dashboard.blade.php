@extends('layouts.admin')

@section('title', 'Diagnostics')

@section('content')
<div>
    <h1 class="text-2xl font-semibold tracking-tight">Diagnostics</h1>
    <p class="mt-1 text-sm text-ink-muted">Runtime, extensions and the configuration this server is running with.</p>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section aria-labelledby="runtime-heading" class="rounded-lg border border-line bg-surface shadow-raised">
        <h2 id="runtime-heading" class="border-b border-line px-5 py-3 text-sm font-semibold">Runtime</h2>
        <dl class="divide-y divide-line text-sm">
            <div class="flex justify-between gap-4 px-5 py-2.5"><dt class="text-ink-muted">PHP</dt><dd class="font-mono tabular-nums">{{ $php }}</dd></div>
            <div class="flex justify-between gap-4 px-5 py-2.5"><dt class="text-ink-muted">Laravel</dt><dd class="font-mono tabular-nums">{{ $laravel }}</dd></div>
            @foreach ($extensions as $extension => $loaded)
                <div class="flex justify-between gap-4 px-5 py-2.5">
                    <dt class="font-mono text-ink-muted">{{ $extension }}</dt>
                    <dd class="{{ $loaded ? 'text-ok' : 'text-ink-muted' }}">{{ $loaded ? 'Loaded' : ($extension === 'tidy' ? 'Missing (tidy directives are skipped)' : 'Missing') }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section aria-labelledby="paths-heading" class="h-fit rounded-lg border border-line bg-surface shadow-raised">
        <h2 id="paths-heading" class="border-b border-line px-5 py-3 text-sm font-semibold">Writable paths</h2>
        <ul class="divide-y divide-line text-sm">
            @foreach ($paths as $path => $writable)
                <li class="flex items-center justify-between gap-4 px-5 py-2.5">
                    <span class="min-w-0 truncate font-mono text-[0.8125rem] text-ink-muted" title="{{ $path }}">{{ $path }}</span>
                    <span class="shrink-0 {{ $writable ? 'text-ok' : 'font-medium text-danger' }}">{{ $writable ? 'Writable' : 'Not writable' }}</span>
                </li>
            @endforeach
        </ul>
    </section>
</div>

<section aria-labelledby="config-heading" class="rounded-lg border border-line bg-surface shadow-raised">
    <h2 id="config-heading" class="border-b border-line px-5 py-3 text-sm font-semibold">Effective configuration <span class="font-normal text-ink-muted">· keys and passwords masked as ***</span></h2>
    <dl class="grid text-sm sm:grid-cols-2">
        @foreach ($config as $key => $value)
            <div class="flex justify-between gap-4 border-b border-line px-5 py-2 sm:odd:border-r">
                <dt class="font-mono text-[0.8125rem] text-ink-muted">{{ $key }}</dt>
                <dd class="min-w-0 truncate text-right font-mono text-[0.8125rem]" title="{{ $value }}">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
</section>
@endsection
