# Saved Feed Presets and Help Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `/help` page and browser-local saved feed presets in the builder sidebar.

**Architecture:** The help page is a static Blade view on a named route. Presets are an Alpine component (`presets`) in `resources/js/app.js` that reads the builder form, stores an array in `localStorage`, and renders the sidebar list; the server only passes configuration (parameter order, URLs) to the view.

**Tech Stack:** Laravel 13, Blade, Tailwind 4, Alpine.js, Pest.

**Spec:** `docs/superpowers/specs/2026-12-13-presets-and-help-design.md`

## Global Constraints

- Storage key: `localStorage['ftr-presets']`, JSON array of `{ id, name, params, created }`.
- `params` never contains `key`.
- No `alert`, `confirm` or `prompt`; no inline `<script>` (enforced by `BuilderTest` "has no inline scripts").
- Feed URLs built client-side use `route('feed.modern')` and the parameter order of `BuilderController::PARAMETERS`, omitting empty values.
- Front-end builds run on the host (`npm run build`), not in ddev.
- Commit only when the user asks.

## Review Focus

- Corrupt or non-array `ftr-presets` value (hand-edited, other app): list loads empty, no JS error. → `load()` wraps `JSON.parse` in try/catch and checks `Array.isArray`.
- `?preset=<id>` for an id that no longer exists (deleted in another tab): builder shows plain "Save as preset", no "Update".
- Checkbox fields send a hidden `0` and a checked `1` under one name: the saved value must be the last one (`FormData.getAll(name).at(-1)`), matching PHP.
- Empty or whitespace-only preset name: Save stays disabled.
- `localStorage` unavailable (private mode, quota): saving fails without breaking the page; the list section shows a one-line notice.

These are browser-side behaviours; no JS test harness exists, so each is a manual check in Task 2 Step 6.

---

### Task 1: Help page

**Files:**
- Create: `resources/views/help.blade.php`
- Modify: `routes/web.php`, `resources/views/layouts/app.blade.php` (header nav)
- Test: `tests/Feature/HelpTest.php`

**Interfaces:**
- Produces: route `help` → `GET /help`, view `help`. Task 2 links to `route('help').'#presets'`.

- [ ] **Step 1: Write the failing tests** (`tests/Feature/HelpTest.php`)

```php
it('renders the help page', function (): void {
    $this->get('/help')->assertOk()
        ->assertSee('<h1', false)
        ->assertSee('id="presets"', false)
        ->assertSee(route('feed.modern', absolute: false))
        ->assertSee(route('extract.modern', absolute: false))
        ->assertSee('makefulltextfeed.php');
});

it('links to help from the header', function (): void {
    $this->get('/')->assertSee('href="'.route('help').'"', false);
});

it('marks help as the current page', function (): void {
    $this->get('/help')->assertSee('href="'.route('help').'" class="nav-link" aria-current="page"', false);
});
```

- [ ] **Step 2: Run** `ddev exec php artisan test --compact tests/Feature/HelpTest.php` — expect 3 failures (404 / missing link).

- [ ] **Step 3: Implement**
  - `routes/web.php`: `Route::view('/help', 'help')->name('help');`
  - Header nav: `Help` as `nav-link` after Status, `aria-current="page"` when `request()->routeIs('help')`.
  - `help.blade.php` extends `layouts.app`, `@section('title', 'Help')`. Sections with ids: `start` (quick start), `options` (each builder field, matching the labels in `builder/index.blade.php`), `presets` (saving, opening, copying; stored per browser, lost when site data is cleared; access key never saved), `readers` (paste the feed URL into any reader), `api` (`/feed` and `/extract`, main parameters `url max links images summary format callback lang`, `inputhtml` on extract, legacy `.php` paths still work), `limits` (item limits, access keys). Table of contents at the top. Body text uses existing tokens (`text-ink`, `text-ink-muted`, `bg-sunken` code blocks).

- [ ] **Step 4: Run** the HelpTest and BuilderTest — expect all pass.

### Task 2: Saved feed presets

**Files:**
- Modify: `app/Http/Controllers/BuilderController.php` (`form()` view data)
- Modify: `resources/views/builder/index.blade.php` (wrapper, save control, sidebar list)
- Modify: `resources/js/app.js` (new `presets` component)
- Test: `tests/Feature/BuilderTest.php`

**Interfaces:**
- Consumes: `route('help')` from Task 1.
- Produces: view data `presets` = `['parameters' => list<string>, 'feedUrl' => string, 'builderUrl' => string]`; Alpine component `presets(config)` with `config = { parameters, feedUrl, builderUrl }`.

- [ ] **Step 1: Write the failing test** (add to `BuilderTest.php`)

```php
it('renders the saved feed controls', function (): void {
    $this->get('/')->assertOk()
        ->assertSee('x-data="presets(', false)
        ->assertSee('Saved feeds')
        ->assertSee('Save as preset')
        ->assertSee(route('help').'#presets', false)
        ->assertSee(e(json_encode(route('feed.modern'))), false);
});
```

- [ ] **Step 2: Run** `ddev exec php artisan test --compact tests/Feature/BuilderTest.php` — expect the new test to fail.

- [ ] **Step 3: Pass config from `BuilderController::form()`**: add `'presets' => ['parameters' => array_values(array_diff(self::PARAMETERS, ['key'])), 'feedUrl' => route('feed.modern'), 'builderUrl' => route('builder.index')]`.

- [ ] **Step 4: Alpine component `presets(config)` in `app.js`**
  - State: `items` (array), `currentId` (from `?preset=` if it matches an item, else null), `naming` (bool), `name`, `editingId`, `renameValue`, `confirmId`, `copiedId`, `unavailable` (bool).
  - `load()` / `persist()`: read/write `localStorage['ftr-presets']`; on any exception set `unavailable = true` and keep `items` as is.
  - `readForm()`: `FormData` of `this.$root.querySelector('form')`; for each name in `config.parameters`, value = `getAll(name).at(-1)`; keep non-empty strings.
  - `query(params)`: `URLSearchParams` in `config.parameters` order.
  - `openUrl(p)` = `${builderUrl}?${query(p.params)}&preset=${p.id}`; `feedUrl(p)` = `${feedUrl}?${query(p.params)}`.
  - `save()` (new; id via `crypto.randomUUID()`, `created` ISO string), `update()` (replace params of `currentId`), `rename(id)`, `remove(id)` (only after `confirmId === id`), `copy(p)` (clipboard, sets `copiedId` for 1.8 s).
  - Name defaults to the URL's host when the field is first shown.

- [ ] **Step 5: Markup in `builder/index.blade.php`**
  - Wrap the page grid in `x-data="presets(@js($presets))"`.
  - Action row: "Save as preset" button (`type="button"`) toggles an inline name input + Save/Cancel; when `currentId` is set, the row shows "Update preset" and "Save as new" instead. Save disabled while `name.trim() === ''`.
  - Sidebar: new block "Saved feeds" above "Use it directly", `x-cloak` until Alpine starts. Each item: name link (`openUrl`), icon buttons with `aria-label`s: Copy feed URL, Rename, Delete (second click within the inline "Delete?" state removes). Empty state: "No saved feeds yet. Fill in the form and choose Save as preset." with a link to `route('help').'#presets'`. `unavailable` notice: "Saving needs browser storage, which is turned off here."

- [ ] **Step 6: Verify**
  - `ddev exec php artisan test --compact` — all pass; `ddev exec vendor/bin/pint --dirty --format agent`; `npm run build`.
  - Manual in the browser: save, reopen (form filled, "Update" shown), update, rename, copy (clipboard holds `/feed?…` without `key`), delete with confirm; each Review Focus case.
