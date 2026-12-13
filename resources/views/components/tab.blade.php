@props(['name', 'label'])
<button type="button" role="tab" data-tab="{{ $name }}" id="tab-{{ $name }}" aria-controls="panel-{{ $name }}"
    x-on:click="select('{{ $name }}')"
    x-bind:aria-selected="(active === '{{ $name }}').toString()"
    x-bind:tabindex="active === '{{ $name }}' ? 0 : -1"
    aria-selected="{{ $name === 'preview' ? 'true' : 'false' }}"
    class="relative -mb-px border-b-2 border-transparent px-3.5 py-2.5 text-sm font-medium text-ink-muted transition-colors duration-150 hover:text-ink aria-selected:border-accent aria-selected:text-ink">
    {{ $label }}
</button>
