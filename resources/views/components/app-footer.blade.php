@php($version = (string) config('app.version'))
<footer class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-5 py-6 text-sm text-ink-muted">
    <span>Full-Text RSS</span>
    @if (preg_match('/^\d+\.\d+\.\d+$/', $version) === 1)
        <a href="https://github.com/steffenr/full-text-rss/releases/tag/v{{ $version }}" target="_blank" rel="noopener noreferrer" class="hover:text-ink">v{{ $version }}</a>
    @else
        <span>{{ $version }}</span>
    @endif
    <a href="https://github.com/steffenr/full-text-rss" target="_blank" rel="noopener noreferrer" class="hover:text-ink">Source</a>
    <a href="https://github.com/steffenr/full-text-rss/blob/main/LICENSE" target="_blank" rel="noopener noreferrer" class="hover:text-ink">AGPL-3.0</a>
</footer>
