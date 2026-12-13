@extends('layouts.app')

@section('title', 'Help')

@section('content')
@php
    $feed = route('feed.modern', absolute: false);
    $extract = route('extract.modern', absolute: false);
    $code = 'rounded bg-sunken px-1.5 py-0.5 font-mono text-[0.875em] text-ink';
    $block = 'overflow-x-auto rounded-md border border-line bg-sunken px-3 py-2.5 font-mono text-[0.8125rem] text-ink';
    $h2 = 'scroll-mt-24 text-lg font-semibold tracking-tight text-ink';
@endphp
<div class="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-14">
    <nav aria-label="On this page" class="h-fit text-sm lg:sticky lg:top-24">
        <p class="font-semibold text-ink">On this page</p>
        <ul class="mt-3 grid gap-1.5 text-ink-muted">
            <li><a href="#start" class="hover:text-ink">Quick start</a></li>
            <li><a href="#options" class="hover:text-ink">Builder options</a></li>
            <li><a href="#presets" class="hover:text-ink">Saved feeds</a></li>
            <li><a href="#readers" class="hover:text-ink">Using a feed in a reader</a></li>
            <li><a href="#api" class="hover:text-ink">Direct use</a></li>
            <li><a href="#limits" class="hover:text-ink">Limits and access keys</a></li>
        </ul>
    </nav>

    <article class="grid max-w-[68ch] gap-10 leading-relaxed text-ink-muted">
        <header>
            <h1 class="text-2xl font-semibold tracking-tight text-balance text-ink sm:text-[1.75rem]">How to use Full-Text RSS</h1>
            <p class="mt-2">Many feeds only carry a teaser. This app fetches each article, extracts its text and republishes the feed with the full content.</p>
        </header>

        <section id="start" aria-labelledby="start-heading" class="grid gap-3">
            <h2 id="start-heading" class="{{ $h2 }}">Quick start</h2>
            <ol class="grid list-decimal gap-1.5 pl-5">
                <li>Open the <a href="{{ route('builder.index') }}" class="text-accent underline">builder</a> and paste the address of a feed, or of a single article.</li>
                <li>Choose <strong class="font-semibold text-ink">Preview items</strong> to see the extracted articles, the RSS and the JSON.</li>
                <li>Happy with it? Copy the <strong class="font-semibold text-ink">Feed URL</strong> from the preview and add it to your reader, or choose <strong class="font-semibold text-ink">Open feed</strong> to see the raw feed.</li>
            </ol>
            <p>RSS, Atom and RDF feeds are expanded item by item. Any other page becomes a feed with a single item.</p>
        </section>

        <section id="options" aria-labelledby="options-heading" class="grid gap-3">
            <h2 id="options-heading" class="{{ $h2 }}">Builder options</h2>
            <dl class="grid gap-3">
                <div><dt class="font-medium text-ink">Items</dt><dd>How many articles the feed contains. The limit is lower without an access key.</dd></div>
                <div><dt class="font-medium text-ink">Links</dt><dd>Keep links as they are, turn them into footnotes, or remove them.</dd></div>
                <div><dt class="font-medium text-ink">Format</dt><dd>RSS 2.0 for readers, or JSON for scripts.</dd></div>
                <div><dt class="font-medium text-ink">Keep images / Add excerpts</dt><dd>Drop images from the text, or add a short summary of about 55 words to each item.</dd></div>
                <div><dt class="font-medium text-ink">Language</dt><dd>Whether and how the language of each article is reported.</dd></div>
                <div><dt class="font-medium text-ink">HTML parser</dt><dd>Automatic works for nearly every page. Switch it only if a page extracts badly.</dd></div>
                <div><dt class="font-medium text-ink">Sanitise HTML</dt><dd>Strips anything unsafe from the content, such as scripts.</dd></div>
                <div><dt class="font-medium text-ink">Drop failed items</dt><dd>Leaves out articles whose text could not be extracted, instead of showing an error message.</dd></div>
                <div><dt class="font-medium text-ink">Link to final URL</dt><dd>Links to the address after redirects.</dd></div>
                <div><dt class="font-medium text-ink">Use page titles</dt><dd>Uses the title of the article page instead of the feed's title.</dd></div>
                <div><dt class="font-medium text-ink">Diagnostics</dt><dd>Shows the extraction log or the fetched HTML in the preview. Only available where the server allows it.</dd></div>
            </dl>
        </section>

        <section id="presets" aria-labelledby="presets-heading" class="grid gap-3">
            <h2 id="presets-heading" class="{{ $h2 }}">Saved feeds</h2>
            <p>Use <strong class="font-semibold text-ink">Save as preset</strong> in the builder to keep the current settings under a name. Saved feeds are listed beside the form:</p>
            <ul class="grid list-disc gap-1.5 pl-5">
                <li>Click a name to load its settings into the builder. Change them, then choose <strong class="font-semibold text-ink">Update preset</strong>, or <strong class="font-semibold text-ink">Save as new</strong> to keep the original.</li>
                <li>The copy icon puts the feed URL on your clipboard.</li>
                <li>Rename or delete a preset with the other two icons. Delete asks once more before it removes anything.</li>
            </ul>
            <p>Presets are stored in this browser only. They are not sent to the server, they do not follow you to another browser or device, and they disappear if you clear the site's data. The access key is never saved.</p>
        </section>

        <section id="readers" aria-labelledby="readers-heading" class="grid gap-3">
            <h2 id="readers-heading" class="{{ $h2 }}">Using a feed in a reader</h2>
            <p>Add the feed URL as a new subscription, the same way as any other feed. The URL carries all your settings, so you can also write one by hand:</p>
            <pre class="{{ $block }}"><code>{{ url($feed) }}?url=https://example.com/feed.xml&amp;max=5</code></pre>
            <p>Your reader fetches this address on its own schedule, like any other feed.</p>
        </section>

        <section id="api" aria-labelledby="api-heading" class="grid gap-3">
            <h2 id="api-heading" class="{{ $h2 }}">Direct use</h2>
            <dl class="grid gap-3">
                <div>
                    <dt class="font-medium text-ink"><code class="{{ $code }}">{{ $feed }}</code></dt>
                    <dd>A feed or article address in, a full-text feed out. RSS 2.0 by default, or JSON with <code class="{{ $code }}">format=json</code>. Add <code class="{{ $code }}">callback=fn</code> for JSONP.</dd>
                </div>
                <div>
                    <dt class="font-medium text-ink"><code class="{{ $code }}">{{ $extract }}</code></dt>
                    <dd>One page in, one flat JSON object out (title, excerpt, date, content and more). Pass your own HTML with <code class="{{ $code }}">inputhtml</code> (at most 2 MB).</dd>
                </div>
            </dl>
            <p>Both accept GET and POST. The builder's options are the query parameters:</p>
            <p><code class="{{ $code }}">url</code> <code class="{{ $code }}">key</code> <code class="{{ $code }}">max</code> <code class="{{ $code }}">links</code> <code class="{{ $code }}">images</code> <code class="{{ $code }}">summary</code> <code class="{{ $code }}">format</code> <code class="{{ $code }}">lang</code> <code class="{{ $code }}">xss</code> <code class="{{ $code }}">exc</code> <code class="{{ $code }}">parser</code> <code class="{{ $code }}">use_effective_url</code> <code class="{{ $code }}">use_extracted_title</code> <code class="{{ $code }}">debug</code></p>
            <p>The original Full-Text RSS paths <code class="{{ $code }}">{{ route('feed.legacy', absolute: false) }}</code> and <code class="{{ $code }}">{{ route('extract.legacy', absolute: false) }}</code> still work, so existing readers, bookmarklets and scripts need no change. New integrations should use the shorter paths above.</p>
        </section>

        <section id="limits" aria-labelledby="limits-heading" class="grid gap-3">
            <h2 id="limits-heading" class="{{ $h2 }}">Limits and access keys</h2>
            <p>Without a key, a feed holds up to {{ config()->integer('fulltext.max_entries', 10) }} items (the default is {{ config()->integer('fulltext.default_entries', 5) }}). Some servers also require a key to use the feed at all. Ask whoever runs this server for one and enter it in the builder's <strong class="font-semibold text-ink">Access key</strong> field.</p>
            <p>Generated feed URLs never contain your key in plain text. They carry a hash of it instead, so you can share or subscribe to them safely.</p>
            <p>Requests are rate limited per client. If you see <em>Too many requests</em>, wait a minute and try again.</p>
        </section>
    </article>
</div>
@endsection
