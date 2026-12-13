@props(['name', 'label', 'hint' => null, 'checked' => false, 'on' => '1', 'off' => '0'])
@php($id = 'field-'.$name)
<div class="flex items-start gap-3">
    <input type="hidden" name="{{ $name }}" value="{{ $off }}">
    <input id="{{ $id }}" name="{{ $name }}" type="checkbox" value="{{ $on }}" @checked($checked)
        @if ($hint) aria-describedby="{{ $id }}-hint" @endif
        class="mt-0.5 size-4.5 shrink-0 rounded border-line-strong accent-[var(--accent)]">
    <div class="grid gap-0.5">
        <label for="{{ $id }}" class="text-sm font-medium text-ink">{{ $label }}</label>
        @if ($hint)
            <p id="{{ $id }}-hint" class="text-[0.8125rem] leading-snug text-ink-muted">{{ $hint }}</p>
        @endif
    </div>
</div>
