@extends('layouts.admin')

@section('title', 'Test '.$host)

@section('content')
<div>
    <a href="{{ route('admin.patterns.edit', $host) }}" class="text-sm text-ink-muted hover:text-ink">← {{ $host }}</a>
    <h1 class="mt-2 text-2xl font-semibold tracking-tight">Test extraction</h1>
    <p class="mt-1 text-sm text-ink-muted">Runs the real pipeline. Nothing is saved.</p>
</div>

<form method="post" action="{{ route('admin.patterns.run', $host) }}" class="grid gap-4 rounded-lg border border-line bg-surface p-5 shadow-raised">
    @csrf
    <x-field name="url" label="Article URL" type="url" required placeholder="https://{{ ltrim($host, '*.') }}/…" :value="old('url', $url)" />
    @error('url')
        <p role="alert" class="-mt-2 text-sm text-danger">{{ $message }}</p>
    @enderror
    <details @if ($content) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Try unsaved pattern text</summary>
        <label for="field-test-content" class="sr-only">Unsaved pattern text</label>
        <textarea id="field-test-content" name="content" rows="8" spellcheck="false" class="mt-3 w-full rounded-md border border-line-strong bg-surface p-3 font-mono text-[0.8125rem]">{{ old('content', $content) }}</textarea>
    </details>
    <div><button type="submit" class="inline-flex h-10 items-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent hover:bg-accent-strong">Run test</button></div>
</form>

@if ($report)
    <section aria-labelledby="report-heading" class="grid gap-6 lg:grid-cols-[18rem_minmax(0,1fr)]">
        <div class="grid content-start gap-4">
            <h2 id="report-heading" class="sr-only">Report</h2>
            <p class="w-fit rounded-full px-2.5 py-0.5 text-sm font-medium {{ $report['success'] ? 'bg-ok-soft text-ok' : 'bg-danger-soft text-danger' }}">{{ $report['success'] ? 'Extracted' : 'Failed' }}</p>
            @if ($report['error'])
                <p class="text-sm text-danger">{{ $report['error'] }}</p>
            @endif
            <dl class="grid gap-2 text-sm">
                @foreach (['Title' => $report['title'], 'Author' => $report['author'], 'Date' => $report['date'], 'Language' => $report['language'], 'Words' => $report['word_count'], 'Stripped nodes' => $report['stripped']] as $label => $value)
                    <div class="flex justify-between gap-4 border-b border-line pb-1.5"><dt class="text-ink-muted">{{ $label }}</dt><dd class="text-right tabular-nums">{{ $value ?? '—' }}</dd></div>
                @endforeach
            </dl>
            <div>
                <h3 class="text-sm font-semibold">Matched host chain</h3>
                <p class="mt-1 font-mono text-[0.8125rem] text-ink-muted">{{ $report['host_chain'] === [] ? 'none (global / auto-detection)' : implode(' → ', $report['host_chain']) }}</p>
            </div>
            <div>
                <h3 class="text-sm font-semibold">Directives used</h3>
                <ul class="mt-1.5 flex flex-wrap gap-1.5">
                    @forelse ($report['directives_used'] as $directive)
                        <li class="rounded bg-sunken px-2 py-0.5 font-mono text-[0.75rem] text-ink-muted">{{ $directive }}</li>
                    @empty
                        <li class="text-sm text-ink-muted">none</li>
                    @endforelse
                </ul>
            </div>
        </div>
        <div class="grid content-start gap-4">
            @if ($report['body_preview'] !== '')
                <div class="max-h-[70vh] overflow-auto rounded-lg border border-line bg-surface p-5"><div class="reader">{!! $report['body_preview'] !!}</div></div>
            @endif
            @if ($report['debug'] !== [])
                <details>
                    <summary class="cursor-pointer text-sm font-medium">Extraction log</summary>
                    <pre class="mt-2 overflow-auto rounded-md bg-code p-3 font-mono text-[0.75rem] leading-relaxed">{{ implode("\n", $report['debug']) }}</pre>
                </details>
            @endif
        </div>
    </section>
@endif
@endsection
