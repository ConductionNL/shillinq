# Declarative pages, group 2: period close and 3-way match

## Why

Ruben decided on 29 Dec 2026 that every page becomes manifest config over the shared widgets. Two Shillinq detail pages were still hand-written views: `PeriodCloseDetail` (1,021 lines) and the 3-way match exception panel (705 lines). They draw their own header, tabs and buttons, so they look and behave unlike the rest of the fleet.

## What changes

- `ThreeWayMatchDetail` becomes a declared detail page. The match's own fields, the divergence and the resolution are in a data widget. Two compare widgets put the supplier invoice next to its purchase order and next to its goods receipt, each side read off the match's own ids. The three dispositions (accept with motivation, file a dispute, reject and block payment) are ribbon actions beside the status pill. Each asks for its required reason and posts the same body to the same endpoint as before, and they show only while the match is unresolved. The server still decides every disposition.
- `ThreeWayMatchExceptionPanel`, its registry entry and its specs are deleted.
- `PeriodCloseDetail` follows in a later PR of the same story.

## Impact

- `src/manifest.d/bookkeeping-purchase-order-3way-08-exception-workflow.json`, `src/registry.js`, the vitest specs of the panel.
- `@conduction/nextcloud-vue` at 2.313.0-dev.60, which reads a compare side's id off the page's record (ConductionNL/nextcloud-vue#3920).
