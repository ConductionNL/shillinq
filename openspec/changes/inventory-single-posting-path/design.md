# Design: inventory-single-posting-path

## Decision: the service path stays

Decided in refinement of ConductionNL/shillinq#4346 and confirmed on `main`
(27 Dec 2026):

- No PHP sets `InventoryValuation.postingEvent`, and nothing fires a
  transition on `InventoryValuation`. The register has had no `postCOGS`,
  `postReceipt` or `postVariance` since ledger-posting-path (29 Sep 2026),
  which removed them because `CogsPosterService` already books every issue
  move and the transitions would have posted it twice.
- The services carry the logic the declarative path cannot express yet: an
  amount computed at run time (FIFO lots or moving average), the per-line
  GR/IR clearing amount, and fail-soft marking of a valuation with
  `pendingCogs` when accounts are missing.
- `InventoryValuation` is one snapshot per item, not one per movement, so a
  lifecycle action on it cannot say which movement it posts. The services key
  on the movement.

`InventoryPostingGuard` was the guard for those transitions. Nothing calls it
and the register names it nowhere, so it is deleted. `InventoryGLConfig`
stays: ConductionNL/shillinq#4609 makes the services read their accounts from
it.

## Where each movement posts

| Movement | Trigger | Poster | Transaction number |
|---|---|---|---|
| Sale dispatch | issue `StockMove` reaches `posted` (`StockMoveTransitionedListener`) | `CogsPosterService::postCogs()` | `COGS-<year>-<movementNumber or id>` |
| Goods receipt | goods receipt note accepted | `GRIRClearingService::createGRIRPosting()` | `GRIR-<grnNumber>-<line id>` |
| Count variance | count reconciled (`CycleCountService::emitAdjustments()`) | a receipt or issue `StockMove`; an issue posts through `CogsPosterService` | as a sale dispatch |

The story assumed the count variance posts through
`InventoryGlAdjustmentPoster`. It does not: that poster serves NRV write-downs
and landed costs, and is left unchanged.

## A second post is a no-op

Every poster already builds a deterministic transaction number from the
movement. `PostedTransactionLookup::existing()` reads the `GLTransaction` with
that number in the same administration; when one exists, the service returns
`posted: false, alreadyPosted: true` with the existing transaction and writes
nothing. A count line that was already posted is also skipped earlier by
`CycleCountService`.

A failing lookup reads as "not posted", so a broken query never blocks a
posting that the service would have made before this change.
