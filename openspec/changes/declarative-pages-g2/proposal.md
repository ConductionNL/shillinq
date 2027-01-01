# Declarative pages, group 2: period close and 3-way match

## Why

Ruben decided on 29 Dec 2026 that every page becomes manifest config over the shared widgets. Two Shillinq detail pages were still hand-written views: `PeriodCloseDetail` (1,021 lines) and the 3-way match exception panel (705 lines). They draw their own header, tabs and buttons, so they look and behave unlike the rest of the fleet.

## What changes

- `ThreeWayMatchDetail` becomes a declared detail page. The match's own fields, the divergence and the resolution are in a data widget. Two compare widgets put the supplier invoice next to its purchase order and next to its goods receipt, each side read off the match's own ids. The three dispositions (accept with motivation, file a dispute, reject and block payment) are ribbon actions beside the status pill. Each asks for its required reason and posts the same body to the same endpoint as before, and they show only while the match is unresolved. The server still decides every disposition.
- `ThreeWayMatchExceptionPanel`, its registry entry and its specs are deleted.
- `PeriodCloseDetail` becomes a declared detail page on `FiscalPeriod`: the four lifecycle transitions are ribbon actions shown only in the state they leave, Reopen asks for its required close reason, and the close checklist is a checklist widget (tick, untick and add while open or closing, read-only after). The assistant flags and the reopen history are data widgets, and a Trial balance link opens the period's trial balance. Its registry entry is removed; `PeriodCloseDetail.vue`, `ReopenPeriodDialog.vue` and their specs are deleted in follow-up PRs of the same story, to keep each PR reviewable.

## Impact

- `src/manifest.d/bookkeeping-purchase-order-3way-08-exception-workflow.json`, `src/registry.js`, the vitest specs of the panel.
- `@conduction/nextcloud-vue` at 2.313.0-dev.60, which reads a compare side's id off the page's record (ConductionNL/nextcloud-vue#3920), then 2.313.0-dev.67 for the checklist widget's actions (ConductionNL/nextcloud-vue#3932).
- `src/manifest.d/bookkeeping-period-close.json` and its spec delta.
