@extends('layouts.app')

@section('title', $feed->title)

@section('content')
<div class="grid grid-cols-[minmax(0,1fr)] gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <a href="{{ route('builder.index', request()->query()) }}" class="inline-flex items-center gap-1.5 text-sm text-ink-muted hover:text-ink">
                <svg aria-hidden="true" viewBox="0 0 16 16" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 4 6 8l4 4"/></svg>
                Edit options
            </a>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-balance">{{ $feed->title }}</h1>
            <p class="mt-1 text-sm text-ink-muted tabular-nums">{{ trans_choice(':count item|:count items', count($items)) }} from {{ parse_url($feed->sourceUrl, PHP_URL_HOST) ?? $feed->sourceUrl }}</p>
        </div>
    </div>

    <div x-data="copy(@js($feedUrl))" class="flex flex-col gap-2 rounded-lg border border-line bg-surface p-3 shadow-raised sm:flex-row sm:items-center">
        <label for="feed-url" class="shrink-0 px-1 text-sm font-medium text-ink">Feed URL</label>
        <input id="feed-url" x-ref="source" type="text" readonly value="{{ $feedUrl }}"
            class="h-9 min-w-0 flex-1 rounded-md border border-line bg-sunken px-2.5 font-mono text-[0.8125rem] text-ink-muted focus:outline-none focus:ring-2 focus:ring-accent/25">
        <div class="flex gap-2">
            <button type="button" x-on:click="copy()" class="inline-flex h-9 min-w-[5.5rem] items-center justify-center gap-1.5 rounded-md bg-accent px-3.5 text-sm font-semibold text-on-accent transition-colors duration-150 hover:bg-accent-strong">
                <svg aria-hidden="true" viewBox="0 0 16 16" class="size-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 3.5v-.5A1.5 1.5 0 0 0 9 1.5H4A1.5 1.5 0 0 0 2.5 3v5A1.5 1.5 0 0 0 4 9.5h.5"/></svg>
                <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
            </button>
            <a href="{{ $feedUrl }}" class="inline-flex h-9 items-center rounded-md border border-line-strong px-3.5 text-sm font-semibold text-ink hover:border-ink-muted">Open</a>
        </div>
        <p class="sr-only" aria-live="polite" x-text="copied ? 'Feed URL copied' : ''"></p>
    </div>

    <div x-data="tabs('preview')" class="grid gap-5">
        <div role="tablist" aria-label="Result views" x-on:keydown="move($event)" class="flex gap-1 overflow-x-auto border-b border-line">
            <x-tab name="preview" label="Preview" />
            <x-tab name="rss" label="RSS" />
            <x-tab name="json" label="JSON" />
            @if ($debug !== null)
                <x-tab name="debug" label="Debug" />
            @endif
        </div>

        <section id="panel-preview" role="tabpanel" aria-labelledby="tab-preview" x-show="active === 'preview'" class="grid gap-5">
            @forelse ($items as $entry)
                <x-item-card :entry="$entry" />
            @empty
                <div class="rounded-lg border border-dashed border-line-strong px-6 py-12 text-center">
                    <p class="font-medium text-ink">No items</p>
                    <p class="mt-1 text-sm text-ink-muted">The source could not be read, or every item was dropped. Try the extraction log under Advanced options.</p>
                </div>
            @endforelse
        </section>

        @foreach (['rss' => $rss, 'json' => $json, 'debug' => $debug] as $name => $code)
            @if ($code !== null)
                <section id="panel-{{ $name }}" role="tabpanel" aria-labelledby="tab-{{ $name }}" tabindex="0" x-show="active === '{{ $name }}'" x-cloak>
                    <pre class="max-h-[70vh] overflow-auto rounded-lg border border-line bg-code p-4 font-mono text-[0.8125rem] leading-relaxed text-ink"><code>{{ $code }}</code></pre>
                </section>
            @endif
        @endforeach
    </div>
</div>
@endsection
