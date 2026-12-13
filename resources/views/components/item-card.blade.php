@props(['entry'])
@php($item = $entry['item'])
<article class="rounded-lg border border-line bg-surface shadow-raised">
    <header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 border-b border-line px-5 py-4">
        <div class="min-w-0">
            <h3 class="text-base font-semibold leading-snug text-balance text-ink">{{ $item->title }}</h3>
            <a href="{{ $item->link }}" class="mt-0.5 block truncate text-sm text-ink-muted hover:text-accent" rel="noopener noreferrer">{{ $entry['domain'] ?? $item->link }}</a>
        </div>
        <dl class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1 text-[0.8125rem] text-ink-muted tabular-nums">
            @if ($entry['failed'])
                <div><dt class="sr-only">Status</dt><dd class="rounded-full bg-danger-soft px-2 py-0.5 font-medium text-danger">Failed</dd></div>
            @else
                <div><dt class="sr-only">Status</dt><dd class="rounded-full bg-ok-soft px-2 py-0.5 font-medium text-ok">Extracted</dd></div>
            @endif
            <div class="flex gap-1"><dt class="sr-only">Length</dt><dd>{{ number_format($entry['words']) }} words</dd></div>
            @if ($item->language)
                <div class="flex gap-1"><dt>Language</dt><dd class="font-medium uppercase text-ink">{{ $item->language }}</dd></div>
            @endif
            @if ($item->type)
                <div><dt class="sr-only">Type</dt><dd>{{ $item->type }}</dd></div>
            @endif
        </dl>
    </header>
    <div class="px-5 py-5">
        @if ($item->author || $item->date)
            <p class="mb-4 text-sm text-ink-muted">
                {{ $item->author }}@if ($item->author && $item->date) · @endif
                @if ($item->date)<time datetime="{{ $item->date->format(DATE_ATOM) }}">{{ $item->date->format('j M Y, H:i') }}</time>@endif
            </p>
        @endif
        <div class="reader">{!! $entry['html'] !!}</div>
    </div>
</article>
