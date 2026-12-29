# Design: invoice-save-vat-route

## The save seam

OpenRegister has no schema-level save hook a register declaration can name; the seam it offers, and the one shillinq already uses for invoice rules (`InvoiceLayoutContrastListener`, `FeeScheduleValidationListener`), is the pair of stoppable pre-save events `ObjectCreatingEvent` and `ObjectUpdatingEvent`. A listener on those events can rewrite the object before it is stored, so the route lands in the same write as the invoice and no second save is needed.

`InvoiceVatRouteListener` is registered on both events through `ListenerRegistrar::registerPreSave()` and acts only on objects of the `ARInvoice` and `Invoice` schemas (via `ListenerSchemaResolver`). The register fragment declares the fields it writes, so they are part of the schema and visible to the bookkeeper.

## Decisions

- **Inputs come from the invoice only.** Country is `buyerCountryCode`, else `placeOfSupplyCountry`. Customer type `business` or `b2b` is B2B, anything else B2C. A VAT id counts as validated only when `viesValidated` is true. The listener does not call VIES itself: an outbound call inside the user's write is what the listener-placement gate refuses, and the VIES result is already stored on the invoice by the flow that validates it.
- **Rate.** The destination's standard rate in force on the invoice date, from `OssRateResolver::resolve()` (a filtered read of `EuVatRate`). Without a rate in force the `ossContext` keeps destination and period and leaves the rate empty, so the gap shows on the OSS return instead of the sale silently dropping off it.
- **Every save re-routes.** An update that moves the buyer to the Netherlands drops the earlier `ossContext`. Invoices without a buyer country are left alone.
- **Webshop invoices are skipped.** They carry `webshop.vatRoute`; their invoicer maps each shop rate to a destination rate per line, which a single standard rate would undo.
- **The warning is a field.** `vatRouteWarning` holds a plain sentence, written on the saved invoice, so the bookkeeper sees why a business sale ended up on the OSS return.
