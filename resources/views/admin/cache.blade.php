@extends('layouts.admin')

@section('title', 'Cache')

@section('content')
<div>
    <h1 class="text-2xl font-semibold tracking-tight">Cache</h1>
    <p class="mt-1 text-sm text-ink-muted">Generated feeds are cached for {{ $ttl }} seconds when caching is on.</p>
</div>

<section aria-labelledby="cache-heading" class="rounded-lg border border-line bg-surface shadow-raised">
    <h2 id="cache-heading" class="sr-only">Cache store</h2>
    <dl class="divide-y divide-line text-sm">
        <div class="flex justify-between gap-4 px-5 py-2.5"><dt class="text-ink-muted">Store</dt><dd class="font-mono">{{ $store }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-2.5"><dt class="text-ink-muted">Feed caching</dt><dd>{{ $enabled ? 'On' : 'Off' }}</dd></div>
        <div class="flex justify-between gap-4 px-5 py-2.5"><dt class="text-ink-muted">Lifetime</dt><dd class="tabular-nums">{{ $ttl }} s</dd></div>
    </dl>
    <div class="flex flex-wrap gap-3 border-t border-line px-5 py-4">
        <form method="post" action="{{ route('admin.cache.clear') }}">
            @csrf
            <input type="hidden" name="scope" value="feeds">
            <button type="submit" class="inline-flex h-9 items-center rounded-md border border-line-strong px-3.5 text-sm font-semibold hover:border-ink-muted">Clear cached feeds</button>
        </form>
        <form method="post" action="{{ route('admin.cache.clear') }}">
            @csrf
            <input type="hidden" name="scope" value="all">
            <button type="submit" class="inline-flex h-9 items-center rounded-md border border-danger/40 px-3.5 text-sm font-semibold text-danger hover:bg-danger-soft">Clear entire store</button>
        </form>
    </div>
</section>
@endsection
