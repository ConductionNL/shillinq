# Client subscription contract facts

## Why
The client portal's contract block (portaliq `client-support-contract`, REQ-CSP-006) shows the package, licences times price, extras, the monthly sum without VAT, the start, the purchase number and where the data is kept. Design question Q2 there asked whether shillinq carries these. Licences and the start are already on the client `subscriptions` collection. The lines (unit price and extras) are on `RecurringInvoiceProfile` but not exposed, and no schema holds a purchase number or a data location.

## What changes
- `RecurringInvoiceProfile` gets `purchaseOrderNumber` and `dataLocation` (both optional strings), in the register fragment `zzzzzzzzz-subscription-contract-facts.json`, version 0.5.0.
- The `client` audience's `subscriptions` collection adds `purchaseOrderNumber` and `dataLocation` to its fields. Scope, join and read-only posture are unchanged.
- Not `lines`: each line also carries `revenueAccount` and `costCenter`, which a client must not see, and the portal can only project whole top-level fields. Showing the lines with just description, quantity and unit price needs a derived field or a nested projection in portaliq; that part stays open on the story.
- The `customer` audience's `subscriptions` collection does not change.

Story: ConductionNL/shillinq#4612.
