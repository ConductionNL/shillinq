## Why

The dashboard's Open creditors figure reads only `APTransaction`. The purchase flow and the Zuiddrecht example set produce `SupplierInvoice` records and no `APTransaction`, so the dashboard shows €0 next to an approved, unpaid invoice of €29,403.

## What changes

- The financial summary also reads `SupplierInvoice`. An invoice in state `approved` (not yet `paid`) counts under Open creditors, with its amount including VAT in euros (the schema stores cents).
- Decided by Ruben on 28 Dec 2026 (story shillinq#4925): the dashboard reads `SupplierInvoice` directly, and no `APTransaction` is written for this story.
- The figure keeps counting open `APTransaction` objects too, so instances that do carry them show the same amount as before.

## Out of scope

- The Open crediteuren table keeps reading `APTransaction`; listing supplier invoices in it is a follow-up.
- Writing a creditor subledger entry when an invoice is approved.
