# Proposal: portal-invoice-paid-date

## Why

The client portal Mijn Conduction (portaliq site mijn-conduction, board conduction/PtDocuments)
draws a paid invoice with the line "Betaald op {date}". ARInvoice already stamps `paidAt` on the
mark-paid and pay-overdue transitions, but the portal manifests do not list it, so portaliq never
receives the date and cannot draw the line.

## What changes

- The customer `salesInvoices` collection lists `paidAt` among its fields. The client and parent
  manifests reuse the customer collections, so they carry it too.
- No schema change: `paidAt` is a declared ARInvoice property.

## Impact

- `lib/Portal/PortalContributionConstants.php` (SALES_INVOICE_FIELDS).
- The portal contribution golden fixture.
- portaliq then authors the line in its site definition (a status date line on the paid status).
