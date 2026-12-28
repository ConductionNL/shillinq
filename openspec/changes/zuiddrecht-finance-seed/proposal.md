## Why

Signed in as Pieter on the Zuiddrecht demo, the shillinq dashboard shows empty skeletons where board shillinq/ShDashboard draws figures. The Zuiddrecht example set seeds the records the asset, VAT, budget, payment run and purchase order boards open, but no debtors, sales invoices or bookkeeping, so the dashboard's receivables, revenue and cash figures have nothing to count.

## What changes

- The Zuiddrecht fragment seeds three debtors (CustomerMaster) and five sales invoices (ARInvoice) in the default administration ADM-001, dated relative to the install day: one overdue, three open, one paid.
- On the creditor side, De Linde's approved supplier invoice for the first delivery of the purchase order IO-2026-0087.
- The general ledger the KPI and series endpoints read: for each of the six full months before the install month, posted and balanced GLTransactions with their GLLines for invoiced services (1110 against 8020), receipts from debtors (1020 against 1110), salaries (4010) and rent with external services (4110, 4800), on the RGS MKB chart the install seeds into ADM-001.
- Then a check that no request the dashboard makes answers 403 for Pieter, with a 1440 screenshot next to the board.

Pieter already has the finance role the board persona needs: his ADM-001 membership has the controller role, and he is in `shillinq_bookkeeper` and `shillinq_controller`.

## Impact

Example-set data only (`lib/Settings/example-sets/zuiddrecht.json`) and its test. No code or schema change.
