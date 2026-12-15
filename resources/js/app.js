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

/**
 * A random UUID v4. `crypto.randomUUID` only exists in secure contexts
 * (HTTPS or localhost), so a plain-HTTP install on a home network needs the
 * `getRandomValues` fallback, which every browser offers everywhere.
 */
const newId = () => {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
};

/**
 * Saved feeds: named sets of builder settings kept in this browser's local
 * storage. Opening a preset loads its settings
 * into the builder (`?preset=<id>` remembers which one, so it can be updated).
 */
Alpine.data('presets', (config) => {
    const KEY = 'ftr-presets';

    return {
        items: [],
        currentId: null,
        unavailable: false,
        naming: false,
        name: '',
        editingId: null,
        renameValue: '',
        confirmId: null,
        copiedId: null,
        notice: '',
        highlightId: null,
        noticeTimer: null,

        /**
         * Confirms a save or update next to the buttons and lights up the preset's
         * list entry for a moment. Only called once the write to storage worked.
         */
        flash(message, id) {
            this.notice = message;
            this.highlightId = id;
            clearTimeout(this.noticeTimer);
            this.noticeTimer = setTimeout(() => {
                this.notice = '';
                this.highlightId = null;
            }, 2500);
        },

        init() {
            this.items = this.load();

            const id = new URLSearchParams(window.location.search).get('preset');
            this.currentId = this.items.some((item) => item.id === id) ? id : null;
        },

        load() {
            try {
                const parsed = JSON.parse(localStorage.getItem(KEY) ?? '[]');

                return Array.isArray(parsed)
                    ? parsed.filter((item) => item && typeof item.id === 'string' && typeof item.name === 'string' && item.params && typeof item.params === 'object')
                    : [];
            } catch {
                return [];
            }
        },

        persist() {
            try {
                localStorage.setItem(KEY, JSON.stringify(this.items));
                this.unavailable = false;
            } catch {
                this.unavailable = true;
            }
        },

        readForm() {
            const data = new FormData(this.$root.querySelector('form'));
            const params = {};

            for (const name of config.parameters) {
                const value = data.getAll(name).at(-1);

                if (typeof value === 'string' && value !== '') {
                    params[name] = value;
                }
            }

            return params;
        },

        query(params) {
            const search = new URLSearchParams();

            for (const name of config.parameters) {
                if (params[name] !== undefined) {
                    search.set(name, params[name]);
                }
            }

            return search.toString();
        },

        openUrl(preset) {
            return `${config.builderUrl}?${this.query(preset.params)}&preset=${encodeURIComponent(preset.id)}`;
        },

        feedUrl(preset) {
            return `${config.feedUrl}?${this.query(preset.params)}`;
        },

        startNaming() {
            let host = '';

            try {
                host = new URL(this.readForm().url ?? '').hostname;
            } catch {
                // no usable URL yet: leave the suggestion empty
            }

            this.name = host;
            this.naming = true;
            this.$nextTick(() => this.$refs.presetName?.focus());
        },

        save() {
            const name = this.name.trim();

            if (name === '') {
                return;
            }

            const preset = { id: newId(), name, params: this.readForm(), created: new Date().toISOString() };

            this.items.push(preset);
            this.currentId = preset.id;
            this.naming = false;
            this.persist();

            if (!this.unavailable) {
                this.flash(`Saved “${name}”`, preset.id);
            }
        },

        update() {
            const preset = this.items.find((item) => item.id === this.currentId);

            if (preset) {
                preset.params = this.readForm();
                this.persist();

                if (!this.unavailable) {
                    this.flash(`Updated “${preset.name}”`, preset.id);
                }
            }
        },

        startRename(preset) {
            this.editingId = preset.id;
            this.renameValue = preset.name;
            this.confirmId = null;
            this.$nextTick(() => this.$refs.renameInput?.focus());
        },

        rename() {
            const preset = this.items.find((item) => item.id === this.editingId);
            const name = this.renameValue.trim();

            if (preset && name !== '') {
                preset.name = name;
                this.persist();
            }

            this.editingId = null;
        },

        remove(id) {
            if (this.confirmId !== id) {
                this.confirmId = id;

                return;
            }

            this.items = this.items.filter((item) => item.id !== id);
            this.confirmId = null;

            if (this.currentId === id) {
                this.currentId = null;
            }

            this.persist();
        },

        async copy(preset) {
            try {
                await navigator.clipboard.writeText(new URL(this.feedUrl(preset), window.location.origin).href);
                this.copiedId = preset.id;
                setTimeout(() => (this.copiedId = null), 1800);
            } catch {
                this.copiedId = null; // clipboard blocked: nothing to confirm
            }
        },
    };
});

/**
 * Light/dark toggle. The choice goes into the `theme` cookie so the server
 * renders data-theme on the next page and nothing flashes; without a choice
 * the page follows the system setting.
 */
Alpine.data('theme', () => {
    const root = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    let fade;

    return {
        dark: false,
        swapped: false,

        init() {
            this.dark = this.isDark();
            system.addEventListener('change', () => (this.dark = this.isDark()));
        },

        isDark() {
            const chosen = root.dataset.theme;

            return chosen ? chosen === 'dark' : system.matches;
        },

        toggle() {
            const next = this.dark ? 'light' : 'dark';

            root.classList.add('theme-anim');
            clearTimeout(fade);
            fade = setTimeout(() => root.classList.remove('theme-anim'), 320);

            root.dataset.theme = next;
            document.cookie = `theme=${next}; path=/; max-age=31536000; SameSite=Lax`;
            this.dark = next === 'dark';

            this.swapped = false;
            requestAnimationFrame(() => (this.swapped = true));
        },
    };
});

window.Alpine = Alpine;
Alpine.start();
