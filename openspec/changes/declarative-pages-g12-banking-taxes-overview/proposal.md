# The BankingCashflowOverview and TaxesOverview pages are manifest config

## Why
The last two hand-written cluster landing pages still hand a static table of link cards to `ClusterOverview`. The library's `links` page draws the same sections, so they become manifest config like their siblings.

## What changes
- `BankingCashflowOverview` (`/banking-cashflow/overview`) and `TaxesOverview` (`/taxes/overview`) become `type: "links"` pages with the sections, cards, routes and queries of the old pages.
- Both components and their registry entries are deleted, and the golden spec now checks the manifest pages of all five landing pages against the recorded output of the old components.
- `ClusterOverview` stays: `CustomRecordTypes` still uses it.

Delivers ConductionNL/shillinq#5503 and ConductionNL/shillinq#5504. Builds on `declarative-pages-g12-sales-purchasing-overview`.
