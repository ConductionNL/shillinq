# Proposal: client-invoice-description

## Why

The board conduction/PtInvoices draws a client's invoices with an Omschrijving (description) column between Betalen voor and Bedrag, for example "SLA Plus december". The client manifest has no such column, so Mijn Conduction cannot draw it. ARInvoice has no `description` property; `invoiceNote` is the free text an invoice carries for that.

## What changes

- The client manifest's `salesInvoices` collection lists `invoiceNote` among its fields and shows it as the Description column, right after the due date.
- The customer and parent manifests do not change.

## Impact

- `lib/Portal/PortalContributionProvider.php` (clientManifest, withDescription).
- Tracks ConductionNL/portaliq#5245.
