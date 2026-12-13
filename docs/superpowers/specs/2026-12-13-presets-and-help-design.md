# Saved feed presets and help page

Short design, approved 2026-12-13.

## Intent

People who build feeds in the builder want to keep the ones they use as
presets: reopen one to tweak and preview it, or grab its feed URL for a
reader. Separately, the app needs a page that explains how to use it.

## Goals

- Save the builder's settings under a name, list them in the builder
  sidebar, and open, update, rename, copy and delete them.
- A `/help` page that covers the builder, presets, readers and the direct
  endpoints.

## Non-goals

- No server-side storage, accounts or sync between browsers ("local storage
  for now").
- No import/export of presets.

## Anti-goals

- Storing the access key in local storage in plain text.
- Browser dialogs (`alert`, `confirm`, `prompt`).

## Approaches

1. **Local storage via Alpine (picked).** Alpine already drives the page;
   one store keeps an array in `localStorage`. No backend, matches "local
   storage for now".
2. Server-side presets (database or files): needs identity the app does not
   have; out of scope.
3. Presets as bookmarkable URLs only: no list to manage; does not meet the
   request.

## Design

- **Preset:** `{ id, name, params, created }`; `params` are the builder's
  form fields except `key`. Stored as a JSON array under
  `localStorage['ftr-presets']`.
- **Save:** "Save as preset" next to "Preview items" / "Open feed" reveals an
  inline name field. When the builder was opened from a preset
  (`?preset=<id>`), it offers "Update" and "Save as new".
- **Sidebar list** ("Saved feeds", above "Use it directly"): name links to
  `/?<params>&preset=<id>`; icons copy the feed URL (`/feed?<params>`, same
  parameter order as the server), rename inline, delete with an inline
  "Delete?" confirmation. Empty state explains how to save one.
- **Help:** `/help` (named route `help`), header link "Help". Sections: quick
  start, builder options, saved feeds (incl. per-browser limits), using a
  feed in a reader, direct use of `/feed` and `/extract` (main parameters,
  JSON/JSONP, legacy `.php` paths), item limits and access keys. Static
  Blade view in the app layout.
- **Tests:** feature tests for the help route and header link, and for the
  builder rendering the preset controls. Preset logic is plain Alpine
  without a JS test harness.

## Left to the builder

Copy wording, icon choice, exact help text.
