# Proposal: spend-analytics-engine-template

## Why

The spend analytics report is app code: `SpendAnalyticsController` (304 lines), `SpendAnalyticsService` (521 lines) and `SpendAnalyticsPanel.vue` (1,451 lines). OpenRegister's report engine now renders report templates, runs exports and schedules, and binds run-time parameters into filters (openregister#17169). Keeping a second report path in shillinq means two places to fix, and no schedule or export for this report.

## What changes

- The four views (spend by supplier, category, cost centre and period) become the report template `spend-analytics` in shillinq's register configuration. Each view is a grouped section over the same sources the service reads today: APTransaction `sum(totalAmount)` by `vendorId`, and GLLine `sum(amount)` by `accountNumber`, `costCenterCode` and `periodId`.
- The administration and the period come in as run-time parameters bound into the section filters.
- The screen and the route read the engine's render (json for the screen, csv, xlsx, ods, html and pdf for exports). Exports and schedules use the engine's.
- The service, controller, interface, their tests and the routes are removed. The panel shrinks to a thin reader of the engine output.

## Out of scope

Cross-tab views (supplier by period): the engine's grouping is still single-field.

## Deliberate points to settle in the parity test

- The GL-backed views raise when the GLLine administration backfill gate is shut (`assertGlScopeIsEnforceable`). The template must keep that behaviour or the change must name why it is dropped.
- The supplier view sums gross totals, the others sum posted expense debits. They stay labelled distinctly.
