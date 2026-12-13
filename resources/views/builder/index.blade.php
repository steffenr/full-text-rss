@extends('layouts.app')

@section('content')
<div class="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-14">
    <section aria-labelledby="builder-heading">
        <h1 id="builder-heading" class="text-2xl font-semibold tracking-tight text-balance sm:text-[1.75rem]">Turn a partial feed into full text</h1>
        <p class="mt-2 max-w-[60ch] text-ink-muted">Paste a feed or an article URL. Preview the extracted items here, or take the feed URL to any reader.</p>

        @if ($error)
            <div role="alert" class="mt-6 flex items-start gap-3 rounded-md border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
                <svg aria-hidden="true" viewBox="0 0 20 20" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="10" cy="10" r="7.5"/><path d="M10 6.2v4.6M10 13.6v.1"/></svg>
                <p><span class="font-semibold">{{ $error }}.</span> Check the address and try again.</p>
            </div>
        @endif

        <form method="get" action="{{ route('builder.result') }}" class="mt-8 grid gap-8">
            <fieldset class="grid gap-5">
                <legend class="sr-only">Source</legend>
                <x-field name="url" label="Feed or article URL" type="url" inputmode="url" autocomplete="url" required
                    placeholder="https://example.com/feed.xml" :value="$values['url'] ?? ''"
                    hint="RSS, Atom and RDF feeds are expanded item by item; any other page becomes a single-item feed." />
                <x-field name="key" label="Access key" type="password" autocomplete="off" :value="$values['key'] ?? ''"
                    hint="Optional. Raises the item limit; the key is replaced by a hash in generated URLs." />
            </fieldset>

            <fieldset class="grid gap-5 border-t border-line pt-7">
                <legend class="float-left mb-1 text-sm font-semibold text-ink">Output</legend>
                <div class="clear-both grid gap-5 sm:grid-cols-3">
                    <x-field name="max" label="Items" type="number" min="1" :max="$defaults['limit']" :value="$values['max'] ?? $defaults['max']"
                        hint="Up to {{ $defaults['limit'] }} without a key." />
                    <x-select name="links" label="Links" :value="$values['links'] ?? 'preserve'"
                        :options="['preserve' => 'Keep links', 'footnotes' => 'As footnotes', 'remove' => 'Remove links']" />
                    <x-select name="format" label="Format" :value="$values['format'] ?? 'rss'"
                        :options="['rss' => 'RSS 2.0', 'json' => 'JSON']" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-toggle name="images" label="Keep images" :checked="($values['images'] ?? '1') !== '0'" />
                    <x-toggle name="summary" label="Add excerpts" hint="A ~55-word summary in each item's description." :checked="($values['summary'] ?? '0') === '1'" />
                </div>
            </fieldset>

            <details class="group border-t border-line pt-6" @if (array_intersect_key($values, array_flip(['lang', 'xss', 'exc', 'parser', 'use_effective_url', 'use_extracted_title', 'debug']))) open @endif>
                <summary class="flex w-fit cursor-pointer list-none items-center gap-2 text-sm font-semibold text-ink hover:text-accent">
                    <svg aria-hidden="true" viewBox="0 0 16 16" class="size-3.5 transition-transform duration-200 ease-out-expo group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 4 4 4-4 4"/></svg>
                    Advanced options
                </summary>
                <div class="mt-5 grid gap-5">
                    <div class="grid gap-5 sm:grid-cols-3">
                        <x-select name="lang" label="Language" :value="$values['lang'] ?? ''"
                            :options="['' => 'Server default', '0' => 'Don\'t report', '1' => 'Declared only', '2' => 'Declared, else detect', '3' => 'Always detect']" />
                        <x-select name="parser" label="HTML parser" :value="$values['parser'] ?? ''"
                            :options="['' => 'Automatic', 'html5php' => 'HTML5', 'libxml' => 'libxml']" />
                        <x-select name="debug" label="Diagnostics" :value="$values['debug'] ?? ''"
                            :options="['' => 'Off', '1' => 'Extraction log', 'rawhtml' => 'Raw HTML', 'parsedhtml' => 'Parsed HTML']"
                            hint="Only where the server allows it." />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-toggle name="xss" label="Sanitise HTML" hint="Strip anything unsafe from item content." :checked="($values['xss'] ?? '0') === '1'" />
                        <x-toggle name="exc" label="Drop failed items" hint="Leave out items whose text could not be extracted." :checked="($values['exc'] ?? '0') === '1'" />
                        <x-toggle name="use_effective_url" label="Link to final URL" hint="Use the address after redirects." :checked="($values['use_effective_url'] ?? '0') === '1'" />
                        <x-toggle name="use_extracted_title" label="Use page titles" hint="Prefer the article's own title over the feed's." :checked="($values['use_extracted_title'] ?? '0') === '1'" />
                    </div>
                </div>
            </details>

            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-7">
                <button type="submit" class="inline-flex h-10 items-center rounded-md bg-accent px-4.5 text-sm font-semibold text-on-accent shadow-raised transition-colors duration-150 hover:bg-accent-strong">
                    Preview items
                </button>
                <button type="submit" formaction="{{ route('feed.legacy') }}" class="inline-flex h-10 items-center rounded-md border border-line-strong bg-surface px-4.5 text-sm font-semibold text-ink transition-colors duration-150 hover:border-ink-muted">
                    Open feed
                </button>
            </div>
        </form>
    </section>

    <aside aria-labelledby="endpoints-heading" class="h-fit rounded-lg border border-line bg-sunken p-5 text-sm leading-relaxed lg:sticky lg:top-8">
        <h2 id="endpoints-heading" class="font-semibold text-ink">Use it directly</h2>
        <p class="mt-2 text-ink-muted">The same options work as query parameters, so existing integrations keep working.</p>
        <dl class="mt-4 grid gap-4">
            <div>
                <dt class="font-medium text-ink">Full-text feed</dt>
                <dd class="mt-1"><code class="block overflow-x-auto rounded bg-surface px-2 py-1.5 font-mono text-[0.8125rem] text-ink-muted">{{ route('feed.legacy', absolute: false) }}?url=…</code></dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Single article as JSON</dt>
                <dd class="mt-1"><code class="block overflow-x-auto rounded bg-surface px-2 py-1.5 font-mono text-[0.8125rem] text-ink-muted">{{ route('extract.legacy', absolute: false) }}?url=…</code></dd>
            </div>
            <div>
                <dt class="font-medium text-ink">JSONP</dt>
                <dd class="mt-1 text-ink-muted">Add <code class="font-mono text-[0.8125rem]">format=json&amp;callback=fn</code>.</dd>
            </div>
        </dl>
    </aside>
</div>
@endsection
