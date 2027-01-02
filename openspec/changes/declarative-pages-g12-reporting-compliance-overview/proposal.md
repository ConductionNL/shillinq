# Declarative pages, group 12: the Reporting & Compliance overview

## Why

Ruben decided on 29 Dec 2026 that every page becomes manifest config over the shared widgets. `ReportingComplianceOverview` on `/reporting-compliance` is still a hand-written view of 609 lines. It draws its own header, its own stats block and its own card grid, so it looks and behaves unlike the rest of the fleet.

## What the page offers today

The inventory that the declared page has to keep:

- A stats block with the number of report types that `GET /api/reporting/types` answers, with its loading and error states.
- A link to the generated reports (`GeneratedReportsIndex`).
- The report catalogue as category-grouped cards. A card of a view report opens its page (`report.route` with `report.query`). Every other card has an output-format picker and a Generate button that opens `GenerateReportDialog`, which posts `/api/reporting/generate` for the active administration (`fetchAdministrationContext`). A success shows a toast with a download link to `/api/reporting/download/{id}`; a failure shows the server's message.

## What changes

- The page becomes a manifest page of a shared type: a links page whose sections are the catalogue's categories (ConductionNL/nextcloud-vue#3777, dynamic sections and stats), with a stats widget for the report count and a link card to the generated reports.
- Generating a report stays where it is: the Generate action on a card opens the same dialog and posts the same body to the same endpoint. The server still decides who may generate what.
- `ReportingComplianceOverview.vue`, its registry entry, its CSS and its specs are deleted, or the component is reduced to the one registered widget the page mounts when a shared widget cannot host the Generate dialog.

## Impact

- `src/manifest.d/reporting-compliance.json`, `src/registry.js`, `src/components/reporting/`, the vitest specs of the page.
- `@conduction/nextcloud-vue` at 2.313.0-dev.68, the first release that carries ConductionNL/nextcloud-vue#3807, which delivered ConductionNL/nextcloud-vue#3767. ConductionNL/nextcloud-vue#3777 arrived earlier, through #3803.

Story: ConductionNL/shillinq#5506.
