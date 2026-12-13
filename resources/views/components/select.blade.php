@props(['name', 'label', 'options', 'value' => null, 'hint' => null])
<x-field :name="$name" :label="$label" :hint="$hint">
    <select id="field-{{ $name }}" name="{{ $name }}"
        @if ($hint) aria-describedby="field-{{ $name }}-hint" @endif
        class="h-10 w-full rounded-md border border-line-strong bg-surface px-2.5 text-[0.9375rem] text-ink transition-colors duration-150 hover:border-ink-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/25">
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
</x-field>
