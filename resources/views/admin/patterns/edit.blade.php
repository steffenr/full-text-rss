@extends('layouts.admin')

@section('title', $host)

@section('content')
<div class="flex flex-wrap items-end justify-between gap-4">
    <div>
        <a href="{{ route('admin.patterns.index') }}" class="text-sm text-ink-muted hover:text-ink">← All patterns</a>
        <h1 class="mt-2 font-mono text-xl font-semibold tracking-tight">{{ $host }}</h1>
        <p class="mt-1 text-sm text-ink-muted">{{ $info ? 'Source: '.$info->source() : 'New pattern — saved to the custom directory.' }}</p>
    </div>
    <a href="{{ route('admin.patterns.test', $host) }}" class="inline-flex h-9 items-center rounded-md border border-line-strong px-3.5 text-sm font-semibold hover:border-ink-muted">Test extraction</a>
</div>

<div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
    <form method="post" action="{{ route('admin.patterns.update', $host) }}" class="grid content-start gap-4">
        @csrf
        @method('put')
        <div class="grid gap-1.5">
            <label for="field-content" class="text-sm font-medium">Pattern file</label>
            <textarea id="field-content" name="content" rows="22" spellcheck="false" aria-describedby="content-hint @error('content') content-errors @enderror"
                class="w-full rounded-md border border-line-strong bg-surface p-3 font-mono text-[0.8125rem] leading-relaxed text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25">{{ old('content', $source) }}</textarea>
            <p id="content-hint" class="text-[0.8125rem] text-ink-muted">One <code class="font-mono">directive: value</code> per line, <code class="font-mono">#</code> for comments. Saving writes the custom file; the standard file is never changed.</p>
            @error('content')
                <ul id="content-errors" role="alert" class="grid gap-1 rounded-md border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
                    @foreach ($errors->get('content') as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @enderror
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="inline-flex h-10 items-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent shadow-raised hover:bg-accent-strong">Save pattern</button>
        </div>
    </form>

    <aside class="grid content-start gap-6">
        <section aria-labelledby="parsed-heading" class="rounded-lg border border-line bg-surface p-4">
            <h2 id="parsed-heading" class="text-sm font-semibold">Parsed directives</h2>
            @if ($directives === [])
                <p class="mt-2 text-sm text-ink-muted">Nothing saved yet.</p>
            @else
                <ul class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($directives as $directive)
                        <li class="rounded bg-sunken px-2 py-0.5 font-mono text-[0.75rem] text-ink-muted">{{ $directive }}</li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($info?->custom)
            <form method="post" action="{{ route('admin.patterns.destroy', $host) }}" x-data x-on:submit="if (! confirm('Delete the custom pattern for {{ $host }}?')) $event.preventDefault()" class="rounded-lg border border-danger/30 p-4">
                @csrf
                @method('delete')
                <p class="text-sm text-ink-muted">Removes the custom file only{{ $info->standard ? '; the standard pattern stays active' : '' }}.</p>
                <button type="submit" class="mt-3 inline-flex h-9 items-center rounded-md border border-danger/40 px-3.5 text-sm font-semibold text-danger hover:bg-danger-soft">Delete custom pattern</button>
            </form>
        @endif
    </aside>
</div>
@endsection
