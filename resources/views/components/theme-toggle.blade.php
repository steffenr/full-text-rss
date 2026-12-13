{{-- Light/dark switch. Both icons are rendered; the dark: variant shows the
     right one before Alpine starts, so the button never appears empty. --}}
<button type="button" x-data="theme" x-on:click="toggle()" x-bind:class="{ 'theme-swap': swapped }"
    x-bind:aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'" aria-label="Switch colour theme"
    {{ $attributes->class('nav-icon border border-line-strong') }}>
    <svg aria-hidden="true" viewBox="0 0 24 24" class="hidden dark:block" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    <svg aria-hidden="true" viewBox="0 0 24 24" class="block dark:hidden" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
</button>
