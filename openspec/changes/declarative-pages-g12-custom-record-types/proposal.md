# The CustomRecordTypes page is manifest config

## Why

`CustomRecordTypes` on `/records` was a routed `type: "custom"` page with its own component (118 lines). It listed the own record types an administrator chose to show, one card each, with an empty state and a warning when the router guard sent a reader there for a type that is not shown. The library's links page can now read its cards from an app endpoint (nextcloud-vue#4013, delivered in #4028), so the page needs no component of its own (story shillinq#5505).

## What changes

- `CustomRecordTypes` becomes a `type: "links"` page in `src/manifest.d/platform-custom-record-types.json`: one section whose `cardsFrom` reads `GET /api/custom-record-types` (`responsePath: types`), each card opening `CustomRecords` with the slug as `schema`.
- The empty state is the section's `emptyText` and the page's `emptyLabel`. The warning for an unavailable type is the page `notice`, filled from `?unavailable=<slug>`, which the router guard still sets.
- `src/components/custom-records/CustomRecordTypes.vue`, its registry entry and the unused `cardSections` helper are removed.
- `@conduction/nextcloud-vue` moves from `2.313.0-dev.68` to `2.313.0-dev.106`, which carries `cardsFrom.url`, `emptyText` and the query notice.
- The notice text now uses the library's `{value}` placeholder instead of `{type}`; the English and Dutch strings follow.

## Impact

`src/manifest.d/platform-custom-record-types.json`, `src/manifest.d.shell.json` (generated), `src/registry.js`, `src/utils/customRecordTypes.js`, `package.json` and its lock file, `l10n/source/en.json` and `nl.json` with the generated Dutch catalogue, and the unit spec `tests/vitest/customRecordTypes.spec.js`. The admin toggle table, the list and detail pages and the router guard are unchanged.

## Not taken

No screenshot: the session had no running Nextcloud stack.
