# Every customer invoice is one ARInvoice

## Why
Two register fragments, `bookings-deposit-to-invoice.json` and `bookkeeping-quote-order-invoice.json`, each declare their own `Invoice` and `InvoiceLine` schema, with different properties (15 and 21 on `Invoice`). No page shows either schema, while the receivables pages, dunning and payment plans are all built on `ARInvoice`. An invoice made from a booking or a sales order therefore lands where nobody sees it (story ConductionNL/shillinq#4323, source ConductionNL/shillinq#1119).

## What changes
- `Invoice` and `InvoiceLine` are removed from both fragments, from the audit-trail and OSS fragments that extended them, and from the register declaration. The register moves to 0.7.2, ARInvoice to 0.22.0, the app to 0.6.0-beta.10.
- The properties ARInvoice lacked are added to it in `register.d/one-customer-invoice.json` (see design.md for the full comparison).
- The booking "complete" action and the quote-to-cash seed invoices name `ARInvoice`, with their lines in `invoiceLines`.
- PHP that reads the `Invoice` or `InvoiceLine` slug reads `ARInvoice` and its `invoiceLines` instead.
- An upgrade step carries existing `Invoice` and `InvoiceLine` objects onto `ARInvoice`, with a `legacyRef` to the source.

## Not in this change
- Pages of their own for booking or order invoices: they show on the existing receivables pages.
