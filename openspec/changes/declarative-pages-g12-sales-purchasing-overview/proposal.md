# The SalesOverview and PurchasingOverview pages are manifest config

## Why
Like `BookkeepingOverview`, these two cluster landing pages are hand-written wrappers that hand a static table of link cards to `ClusterOverview`. The library's `links` page type draws the same sections, so they become manifest config.

## What changes
- `SalesOverview` (`/sales/overview`) and `PurchasingOverview` (`/purchasing/overview`) become `type: "links"` pages with the sections, cards, routes and queries of the old pages.
- Both components and their registry entries are deleted. The menu opens each page by its id, under the same rights.
- `BankingCashflowOverview` and `TaxesOverview` keep `ClusterOverview` until their own stories.

Delivers ConductionNL/shillinq#5501 and ConductionNL/shillinq#5502. Builds on `declarative-pages-g12-bookkeeping-overview`.
