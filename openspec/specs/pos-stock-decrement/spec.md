---
status: done
---

# Spec: pos-stock-decrement

**Status:** done
**Scope:** shillinq
**OpenSpec changes:**
- inventory-pos-decrement (2026-11-25, archived)

## Purpose

A POS sale settled in pipelinq moves shillinq's stock: shillinq consumes
pipelinq's typed `PosStockMovedEvent`, issues each sold line through the
existing stock-issue pipeline, posts its COGS, and surfaces a line it cannot
match instead of dropping it.

## Requirements

### Requirement: A completed pipelinq POS sale SHALL decrement shillinq stock and post COGS

When pipelinq commits a POS sale, shillinq MUST decrement the on-hand quantity
of each sold inventory item and post the corresponding COGS journal entry, by
consuming a typed cross-app stock event (`PosStockMovedEvent`) — reusing the
existing `SalesDispatchStockIssueService` + `InventoryGlAdjustmentPoster` path,
not a bespoke decrement engine. Processing MUST be idempotent on the POS
transaction id, and a sold line whose product cannot be matched to a shillinq
inventory item MUST be surfaced to an audit/reconciliation view rather than
silently dropped.

This requirement is BLOCKED until pipelinq emits the producer event; shillinq
MUST NOT ship the consumer listener before then (an unfired-event listener is an
orphaned capability).

#### Scenario: A POS sale decrements the matching inventory item and posts COGS

- **GIVEN** a shillinq inventory item keyed by SKU `SKU-1001` with on-hand quantity 10, and a pipelinq POS sale of 3 units of `SKU-1001`
- **WHEN** pipelinq commits the sale and emits `PosStockMovedEvent` carrying `{productRef: "SKU-1001", qty: 3, posTxnId: "POS-2026-0001"}`
- **THEN** shillinq's listener MUST decrement the item's on-hand quantity to 7 and post a COGS journal entry for the 3 units, via `SalesDispatchStockIssueService` / `InventoryGlAdjustmentPoster`
- @e2e tests/e2e/inventory-pos-decrement.spec.ts; also proved by phpunit tests/Unit/Listener/PosStockDecrementListenerTest.php::testPosSaleProducesIssueMoveThatDrivesCogsPostingAndIsIdempotent and ::testMatchedLineDelegatesToIssueForDelivery

#### Scenario: A redelivered event does not double-decrement

- **GIVEN** `PosStockMovedEvent` for `posTxnId: "POS-2026-0001"` has already been processed
- **WHEN** the same event is delivered again (at-least-once transport)
- **THEN** shillinq MUST treat it as a no-op and MUST NOT decrement stock or post COGS a second time
- @e2e exclude a redelivery cannot be caused from outside pipelinq, which dispatches the event once per settle (the browser test in tests/e2e/inventory-pos-decrement.spec.ts is a fixme for that reason); covered by phpunit tests/Unit/Listener/PosStockDecrementListenerTest.php::testPosSaleProducesIssueMoveThatDrivesCogsPostingAndIsIdempotent, which handles the same event twice and asserts no second StockMove and no second COGS entry

#### Scenario: An unmatched product line is audited, not dropped

- **GIVEN** a `PosStockMovedEvent` line whose `productRef` matches no shillinq inventory item
- **WHEN** the listener processes the event
- **THEN** the line MUST be recorded to a reconciliation/audit surface and logged — and MUST NOT silently vanish, so stock drift is always visible
- @e2e tests/e2e/inventory-pos-decrement.spec.ts; also proved by phpunit tests/Unit/Listener/PosStockDecrementListenerTest.php::testUnmatchedLineIsAuditedNotDropped, ::testEmptyProductRefIsAuditedNotDropped and ::testMixedMatchedAndUnmatchedLinesBothHandled
