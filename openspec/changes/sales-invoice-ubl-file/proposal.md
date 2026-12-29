# A sent sales invoice offers its UBL file on the portal

## Why

A client who receives an invoice through the portal can open its pdf, but has to retype the invoice into her own bookkeeping. Shillinq already renders an outbound UBL 2.1 document (Peppol BIS Billing 3.0, NLCIUS) for every invoice it sends, and embeds it in the pdf, but never keeps it as a file of its own. The invoice's `ublRef` is declared and stays empty. Portaliq's client support contract (ConductionNL/portaliq#5104, scenario "An open invoice") expects the invoice to show both the pdf and the UBL file.

## What changes

- When shillinq sends a sales invoice (email, Peppol, post or none) and the send does not fail, it stores the invoice's UBL file on the invoice as `Factuur-<invoiceNumber>.xml`, shares it, and sets `ublRef` to that file's id.
- The file is written only for a sent invoice (lifecycle state issued, overdue, disputed or paid). A draft or an invoice waiting for approval gets none.
- An invoice that already names its UBL file keeps it: a second send writes no second file.
- The `invoiceDocuments` provider needs no change: it lists every shared file on the invoice, so the UBL file appears beside the pdf with its own type, `application/xml`.

## Out of scope

- Transmitting the invoice over Peppol (ConductionNL/shillinq#1683).
- Writing a UBL file for invoices sent before this change.

## Story

ConductionNL/shillinq#4500
