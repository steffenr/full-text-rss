@props(['name', 'label', 'hint' => null, 'type' => 'text', 'value' => null])
@php($id = 'field-'.$name)
<div {{ $attributes->only('class')->merge(['class' => 'grid content-start gap-1.5']) }}>
    <label for="{{ $id }}" class="text-sm font-medium text-ink">{{ $label }}</label>
    @if ($slot->isEmpty())
        <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $value }}"
            @if ($hint) aria-describedby="{{ $id }}-hint" @endif
            {{ $attributes->except('class')->merge(['class' => 'h-10 w-full rounded-md border border-line-strong bg-surface px-3 text-[0.9375rem] text-ink placeholder:text-ink-muted/80 transition-colors duration-150 hover:border-ink-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25']) }}>
    @else
        {{ $slot }}
    @endif
    @if ($hint)
        <p id="{{ $id }}-hint" class="text-[0.8125rem] leading-snug text-ink-muted">{{ $hint }}</p>
    @endif
</div>
