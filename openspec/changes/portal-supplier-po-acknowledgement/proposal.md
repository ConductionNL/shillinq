# A supplier acknowledges a purchase order on the portal

## Why

A supplier who signs in to the portal can read the purchase orders issued to them and nothing more. To say an order arrived they phone or e-mail the buyer. The buyer has no record of it on the order.

## What changes

- `PurchaseOrder` gets `acknowledgedAt` and `acknowledgedBySupplierId`, and an `acknowledge` transition from `sent` to `sent`. No new state, so receiving, invoicing and cancelling an order work as before. Register version 0.7.9, schema version 0.3.0.
- The supplier manifest declares an `acknowledge-order` row action on `purchaseOrders`, offered only for an order in state `sent`.
- A receiver, `POST /api/portal/purchase-orders/acknowledge`, verifies portaliq's `X-Portal-Subject` assertion like the payment and subscription receivers do, checks the order is the supplier's own, and applies the transition.
- The buyer's purchase order detail shows when the supplier acknowledged it.

## Out of scope

Rejecting an order, proposing another delivery date, and notifying the buyer by mail.

Spec: `specs/portal-supplier-po-acknowledgement/spec.md`.
