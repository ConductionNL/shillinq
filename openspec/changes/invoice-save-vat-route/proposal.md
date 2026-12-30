# Proposal: invoice-save-vat-route

## Why

`OssInvoiceRouter` decides whether a sale to another EU member state is domestic, an intra-Community supply (ICP) or an OSS sale. Only the webshop invoicer asked it. An invoice that a bookkeeper creates directly never got an `ossContext`, so it never reached the OSS return or the threshold counter, while both read only that field (REQ-OSS-014, REQ-OSS-006). Source: ConductionNL/shillinq#1105, story ConductionNL/shillinq#4315.

## What changes

- Every save of an `ARInvoice` or `Invoice` with a buyer country is routed before it is stored: `vatRoute` (domestic, icp or oss), the `ossContext` of an OSS sale and, for a business without a validated VAT id, a `vatRouteWarning`.
- The invoice schemas gain `vatRoute`, `vatRouteWarning` and (on ARInvoice) `viesValidated`; Invoice gains `buyerCountryCode` and `customerType`.
- A webshop invoice keeps the route its invoicer decided per order line.

## Impact

- New listener `lib/Listener/InvoiceVatRouteListener.php`, registered on OpenRegister's two pre-save events.
- New register fragment `lib/Settings/register.d/invoice-save-vat-route.json`.
- `OssInvoiceRouter::route()` gains a second production caller, so gate 57 no longer sees it as reachable from the webshop only.
