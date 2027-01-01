# The BookkeepingOverview page is manifest config

## Why
`BookkeepingOverview` is a hand-written wrapper that hands a static table of link cards to the shared `ClusterOverview`. The library's `links` page type groups cards in titled sections, so the page can be manifest config and share the fleet's page chrome.

## What changes
- `BookkeepingOverview` on `/bookkeeping/overview` becomes a `type: "links"` page with the five sections of the old page (ledger, dimensions, framework, consolidation, payroll) and the same cards, routes and queries.
- `BookkeepingOverview.vue` and its registry entry are deleted. The menu still opens the page by its id, so everyone who reached it before still does, under the same menu rights.
- The other four cluster landing pages keep `ClusterOverview` until their own stories convert them.

Requires `@conduction/nextcloud-vue` with the sections option of the links page (ConductionNL/nextcloud-vue#3803, in 2.313.0-dev.67, the version already pinned).
