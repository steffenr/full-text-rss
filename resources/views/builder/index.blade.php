@extends('layouts.app')

@section('content')
<div x-data="presets(@js($presets))" class="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[minmax(0,1fr)_20rem] lg:gap-14">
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
                <button type="submit" formaction="{{ route('feed.modern') }}" class="inline-flex h-10 items-center rounded-md border border-line-strong bg-surface px-4.5 text-sm font-semibold text-ink transition-colors duration-150 hover:border-ink-muted">
                    Open feed
                </button>
                <button type="button" x-show="!naming" x-cloak x-on:click="startNaming()" class="inline-flex h-10 items-center rounded-md px-3 text-sm font-semibold text-accent transition-colors duration-150 hover:bg-accent-soft">
                    Save as preset
                </button>
                <template x-if="currentId && !naming">
                    <button type="button" x-on:click="update()" class="inline-flex h-10 items-center rounded-md px-3 text-sm font-semibold text-accent transition-colors duration-150 hover:bg-accent-soft">
                        Update preset
                    </button>
                </template>
                {{-- Visible confirmation; the sr-only twin below is the live region screen readers hear. --}}
                <span x-show="notice" x-cloak x-transition.opacity.duration.200ms aria-hidden="true" class="inline-flex items-center gap-1.5 text-sm font-medium text-ok">
                    <svg viewBox="0 0 16 16" class="size-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3.5 8.5 3 3 6-7"/></svg>
                    <span x-text="notice"></span>
                </span>
                <p class="sr-only" role="status" x-text="notice"></p>
            </div>

            <div x-show="naming" x-cloak class="-mt-4 flex flex-wrap items-center gap-2" role="group" aria-label="Save as preset">
                <label for="preset-name" class="sr-only">Preset name</label>
                <input id="preset-name" x-ref="presetName" x-model="name" type="text" maxlength="60" placeholder="Name this preset"
                    x-on:keydown.enter.prevent="save()" x-on:keydown.escape="naming = false"
                    class="h-10 min-w-0 flex-1 rounded-md border border-line-strong bg-surface px-3 text-[0.9375rem] text-ink placeholder:text-ink-muted/80 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25">
                <button type="button" x-on:click="save()" x-bind:disabled="name.trim() === ''" class="inline-flex h-10 items-center rounded-md bg-accent px-4 text-sm font-semibold text-on-accent transition-colors duration-150 hover:bg-accent-strong disabled:cursor-not-allowed disabled:opacity-50">
                    <span x-text="currentId ? 'Save as new' : 'Save'">Save</span>
                </button>
                <button type="button" x-on:click="naming = false" class="inline-flex h-10 items-center rounded-md px-3 text-sm font-medium text-ink-muted hover:text-ink">Cancel</button>
            </div>
        </form>
    </section>

    <aside aria-labelledby="endpoints-heading" class="grid h-fit gap-6 lg:sticky lg:top-24">
    <section aria-labelledby="presets-heading" class="rounded-lg border border-line bg-sunken p-5 text-sm leading-relaxed">
        <h2 id="presets-heading" class="font-semibold text-ink">Saved feeds</h2>
        <p x-show="unavailable" x-cloak role="status" class="mt-2 text-danger">Saving needs browser storage, which is turned off here.</p>
        <p x-show="items.length === 0" x-cloak class="mt-2 text-ink-muted">No saved feeds yet. Fill in the form and choose <span class="font-medium text-ink">Save as preset</span>. <a href="{{ route('help') }}#presets" class="text-accent underline">How it works</a></p>
        <ul x-show="items.length > 0" x-cloak class="mt-3 grid gap-1">
            <template x-for="preset in items" x-bind:key="preset.id">
                <li class="rounded-md transition-shadow duration-300" x-bind:class="[preset.id === currentId ? 'bg-accent-soft' : '', preset.id === highlightId ? 'ring-2 ring-ok/60' : '']">
                    <form x-show="editingId === preset.id" x-on:submit.prevent="rename()" class="flex items-center gap-1 p-1">
                        <label class="sr-only" x-bind:for="'rename-' + preset.id">Preset name</label>
                        <input x-bind:id="'rename-' + preset.id" x-ref="renameInput" x-model="renameValue" type="text" maxlength="60" x-on:keydown.escape="editingId = null"
                            class="h-8 min-w-0 flex-1 rounded-md border border-line-strong bg-surface px-2 text-sm text-ink focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25">
                        <button type="submit" class="h-8 rounded-md px-2 text-sm font-semibold text-accent hover:bg-accent-soft">Save</button>
                    </form>
                    <div x-show="editingId !== preset.id" class="flex items-center gap-1">
                        <a x-bind:href="openUrl(preset)" x-text="preset.name" x-bind:aria-current="preset.id === currentId ? 'true' : null"
                            class="min-w-0 flex-1 truncate rounded-md px-2 py-1.5 font-medium text-ink no-underline hover:text-accent"></a>
                        <template x-if="confirmId === preset.id">
                            <span class="flex items-center gap-1">
                                <button type="button" x-on:click="remove(preset.id)" class="h-8 rounded-md px-2 text-sm font-semibold text-danger hover:bg-danger-soft">Delete?</button>
                                <button type="button" x-on:click="confirmId = null" class="h-8 rounded-md px-2 text-sm text-ink-muted hover:text-ink">Keep</button>
                            </span>
                        </template>
                        <template x-if="confirmId !== preset.id">
                            <span class="flex items-center">
                                <button type="button" x-on:click="copy(preset)" x-bind:aria-label="'Copy feed URL of ' + preset.name" x-bind:title="copiedId === preset.id ? 'Copied' : 'Copy feed URL'" class="nav-icon !size-8">
                                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" x-show="copiedId !== preset.id"><rect x="5.5" y="5.5" width="8" height="8" rx="1.5"/><path d="M10.5 3.5v-.5A1.5 1.5 0 0 0 9 1.5H4A1.5 1.5 0 0 0 2.5 3v5A1.5 1.5 0 0 0 4 9.5h.5"/></svg>
                                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-show="copiedId === preset.id" x-cloak><path d="m3.5 8.5 3 3 6-7"/></svg>
                                </button>
                                <button type="button" x-on:click="startRename(preset)" x-bind:aria-label="'Rename ' + preset.name" title="Rename" class="nav-icon !size-8">
                                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 2.5 13.5 5 5.5 13l-3 .5.5-3z"/></svg>
                                </button>
                                <button type="button" x-on:click="remove(preset.id)" x-bind:aria-label="'Delete ' + preset.name" title="Delete" class="nav-icon !size-8">
                                    <svg aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.5 8.5h6l.5-8.5"/></svg>
                                </button>
                            </span>
                        </template>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    <section class="rounded-lg border border-line bg-sunken p-5 text-sm leading-relaxed">
        <h2 id="endpoints-heading" class="font-semibold text-ink">Use it directly</h2>
        <p class="mt-2 text-ink-muted">The same options work as query parameters, so existing integrations keep working.</p>
        <dl class="mt-4 grid gap-4">
            <div>
                <dt class="font-medium text-ink">Full-text feed</dt>
                <dd class="mt-1"><code class="block overflow-x-auto rounded bg-surface px-2 py-1.5 font-mono text-[0.8125rem] text-ink-muted">{{ route('feed.modern', absolute: false) }}?url=…</code></dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Single article as JSON</dt>
                <dd class="mt-1"><code class="block overflow-x-auto rounded bg-surface px-2 py-1.5 font-mono text-[0.8125rem] text-ink-muted">{{ route('extract.modern', absolute: false) }}?url=…</code></dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Legacy paths</dt>
                <dd class="mt-1 text-ink-muted"><code class="font-mono text-[0.8125rem]">{{ route('feed.legacy', absolute: false) }}</code> and <code class="font-mono text-[0.8125rem]">{{ route('extract.legacy', absolute: false) }}</code> still work.</dd>
            </div>
            <div>
                <dt class="font-medium text-ink">JSONP</dt>
                <dd class="mt-1 text-ink-muted">Add <code class="font-mono text-[0.8125rem]">format=json&amp;callback=fn</code>.</dd>
            </div>
        </dl>
    </section>
    </aside>
</div>
@endsection
