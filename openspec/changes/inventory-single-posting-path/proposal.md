# Proposal: inventory-single-posting-path

Tracking: ConductionNL/shillinq#4346 (source ConductionNL/shillinq#1112).

## Why

The inventory-cogs-posting spec still describes two ways to post a stock
movement to the ledger: the declarative `postCOGS`, `postReceipt` and
`postVariance` transitions on `InventoryValuation`, and the posting services.
The transitions were removed from the register on 29 Sep 2026, but their guard
class `InventoryPostingGuard` stayed, and the spec still promises them. Nothing
sets `postingEvent` or fires the transitions. A reader cannot tell which path
books a sale, and neither path refused a second post of the same movement.

## What changes

- The posting services are the one path:
  - a sale dispatch posts its cost of goods sold through `CogsPosterService`,
    driven by the posted issue `StockMove`;
  - a goods receipt posts its GR/IR clearing through `GRIRClearingService`
    when the goods receipt note is accepted;
  - a count variance becomes a receipt or issue `StockMove` in
    `CycleCountService`, and an issue move posts through `CogsPosterService`.
- `InventoryPostingGuard`, which nothing calls, is deleted with its tests.
- Both services look up the transaction number they are about to write and
  return "already posted" instead of writing a second transaction.
- The spec describes this path instead of the lifecycle actions.

## Out of scope

- Reading the posting accounts from `InventoryGLConfig` instead of app config
  (ConductionNL/shillinq#4609).
- Booking a positive count variance to the ledger: a receipt move from a count
  has no GL posting today, and this change does not add one.
