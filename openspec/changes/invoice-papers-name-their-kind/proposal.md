# An invoice's papers name their kind

## Why

The portal draws a "pdf · UBL" link on every invoice row (board PtInvoices). Shillinq already stores and shares the UBL file of a sent invoice, and the `invoiceDocuments` provider lists it, but every entry says `kind: document`, so the portal cannot tell the pdf from the UBL file.

## What changes

- `InvoiceDocuments` gives each entry a `kind`: `PDF` for a pdf, `UBL` for the invoice's XML file, `document` for anything else (no badge).
- An invoice that has no UBL file, such as a draft, lists none.

## Out of scope

- Writing the UBL file (done by `sales-invoice-ubl-file`).
- How the portal labels a kind (ConductionNL/portaliq#5245).

## Story

ConductionNL/shillinq#5124
