import Alpine from 'alpinejs';

/**
 * Accessible tabs: arrow keys move between tabs, Home/End jump to the ends.
 * The active tab comes from the location hash so tabs are linkable.
 */
Alpine.data('tabs', (initial = 'preview') => ({
    active: initial,

    init() {
        const fromHash = window.location.hash.replace('#', '');

        if (fromHash && this.$root.querySelector(`[data-tab="${CSS.escape(fromHash)}"]`)) {
            this.active = fromHash;
        }
    },

    select(name) {
        this.active = name;
        history.replaceState(null, '', `#${name}`);
    },

    move(event) {
        const tabs = [...this.$root.querySelectorAll('[role="tab"]')];
        const index = tabs.indexOf(event.target);
        const next = {
            ArrowRight: (index + 1) % tabs.length,
            ArrowLeft: (index - 1 + tabs.length) % tabs.length,
            Home: 0,
            End: tabs.length - 1,
        }[event.key];

        if (next === undefined) {
            return;
        }

        event.preventDefault();
        tabs[next].focus();
        this.select(tabs[next].dataset.tab);
    },
}));

/**
 * Copy a value to the clipboard and confirm for a moment.
 */
Alpine.data('copy', (value) => ({
    copied: false,

    async copy() {
        try {
            await navigator.clipboard.writeText(value);
            this.copied = true;
            setTimeout(() => (this.copied = false), 1800);
        } catch {
            this.$refs.source?.select();
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();
