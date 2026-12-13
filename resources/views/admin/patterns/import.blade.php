@extends('layouts.admin')

@section('title', 'Import patterns')

@section('content')
<div>
    <a href="{{ route('admin.patterns.index') }}" class="text-sm text-ink-muted hover:text-ink">← All patterns</a>
    <h1 class="mt-2 text-2xl font-semibold tracking-tight">Import upstream patterns</h1>
    <p class="mt-1 max-w-prose text-sm text-ink-muted">
        Mirrors the community-maintained <span class="font-medium text-ink">ftr-site-config</span> collection into the standard pattern directory.
        Custom patterns are never changed. Check the repository's licence before redistributing the files.
    </p>
</div>

@error('archive')
    <p role="alert" class="rounded-md border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">{{ $message }}</p>
@enderror

<section aria-labelledby="source-heading" class="rounded-lg border border-line bg-surface shadow-raised">
    <h2 id="source-heading" class="sr-only">Source</h2>
    <dl class="divide-y divide-line text-sm">
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 px-5 py-2.5"><dt class="text-ink-muted">Archive</dt><dd class="min-w-0 break-all font-mono text-[0.8125rem]">{{ $source }}</dd></div>
        <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 px-5 py-2.5"><dt class="text-ink-muted">Last import</dt><dd class="tabular-nums">{{ $last['imported_at'] ?? 'never' }}</dd></div>
        @isset($last['hash'])
            <div class="flex flex-wrap justify-between gap-x-4 gap-y-1 px-5 py-2.5"><dt class="text-ink-muted">Archive SHA-256</dt><dd class="font-mono text-[0.75rem] text-ink-muted">{{ Str::limit($last['hash'], 16, '…') }}</dd></div>
        @endisset
    </dl>
    <form method="post" action="{{ route('admin.patterns.import.preview') }}" class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">
        @csrf
        <button type="submit" class="inline-flex h-10 items-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent hover:bg-accent-strong">Download and preview</button>
        <span class="text-sm text-ink-muted">Nothing is written until you apply.</span>
    </form>
</section>

@if ($diff)
    <section aria-labelledby="diff-heading" class="grid gap-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 id="diff-heading" class="text-lg font-semibold">Changes</h2>
            <p class="text-sm tabular-nums text-ink-muted">
                <span class="text-ok">{{ count($diff->added) }} added</span> ·
                <span class="text-ink">{{ count($diff->changed) }} changed</span> ·
                <span class="text-danger">{{ count($diff->removed) }} removed</span> ·
                {{ $diff->unchanged }} unchanged
            </p>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            @foreach (['Added' => $diff->added, 'Changed' => $diff->changed, 'Removed' => $diff->removed] as $label => $names)
                <details class="h-fit rounded-lg border border-line bg-surface" @if (count($names) > 0 && count($names) <= 25) open @endif>
                    <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium">{{ $label }} <span class="tabular-nums text-ink-muted">({{ count($names) }})</span></summary>
                    <ul class="max-h-72 overflow-auto border-t border-line px-4 py-2 font-mono text-[0.8125rem] leading-6 text-ink-muted">
                        @forelse ($names as $name)
                            <li>{{ $name }}</li>
                        @empty
                            <li>none</li>
                        @endforelse
                    </ul>
                </details>
            @endforeach
        </div>

        @if ($diff->skipped !== [])
            <details class="rounded-lg border border-line bg-surface">
                <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium">Skipped entries <span class="tabular-nums text-ink-muted">({{ count($diff->skipped) }})</span></summary>
                <ul class="max-h-60 overflow-auto border-t border-line px-4 py-2 text-[0.8125rem] leading-6">
                    @foreach ($diff->skipped as $entry => $reason)
                        <li><span class="font-mono">{{ $entry }}</span> <span class="text-ink-muted">— {{ $reason }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif

        <form method="post" action="{{ route('admin.patterns.import.apply') }}" class="flex flex-wrap items-center gap-3">
            @csrf
            <button type="submit" @disabled($diff->isEmpty()) class="inline-flex h-10 items-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent hover:bg-accent-strong disabled:cursor-not-allowed disabled:opacity-50">Apply import</button>
            <span class="text-sm text-ink-muted">{{ $diff->isEmpty() ? 'The standard patterns are already up to date.' : 'Writes the standard directory; custom overrides stay in effect.' }}</span>
        </form>
    </section>
@endif
@endsection
