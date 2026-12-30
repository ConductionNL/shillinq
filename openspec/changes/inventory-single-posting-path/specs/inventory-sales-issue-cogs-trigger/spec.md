## MODIFIED Requirements

### Requirement: REQ-002: A sale dispatch MUST feed the existing valuation and COGS pipeline unchanged

The `StockMove` created per REQ-001 MUST be a normal, unmodified `StockMove`
row — it MUST trigger the existing `StockMoveTransitionedListener` →
`FifoValuationService` / `MovingAverageValuationService` →
`CogsPosterService` pipeline exactly as an issue move from any other
source would. This capability MUST NOT compute valuation or post GL
entries directly. `CogsPosterService` is the only path that posts the
dispatch: no lifecycle transition on `InventoryValuation` posts it, and a
second post of the same move writes no second transaction.

#### Scenario: A dispatch-issued StockMove posts COGS through the existing pipeline

@e2e exclude covered by tests/Unit/Listener/StockMoveTransitionedListenerTest.php::testIssueWithAverageSnapshotPostsCogs and tests/Unit/Service/CogsPosterServiceTest.php::testBalancedTransactionWhenAccountsConfigured (phpunit)

- **GIVEN** an active `InventoryValuation` snapshot with a computable
  `unitCost` and an active `InventoryGLConfig` for the administration
- **WHEN** a `Delivery` confirmation issues a `StockMove` per REQ-001
- **THEN** `CogsPosterService::postCogs()` MUST be invoked by the existing
  `StockMoveTransitionedListener` dispatch (same code path as a
  cycle-count-driven issue move), and a balanced `GLTransaction` MUST be
  posted.

#### Scenario: A dispatch posted twice books once

@e2e exclude covered by tests/Unit/Service/SinglePostingPathTest.php::testASaleDispatchPostsOnce (phpunit)

- **GIVEN** a dispatch-issued `StockMove` whose COGS is already posted
- **WHEN** `CogsPosterService::postCogs()` runs for it again
- **THEN** no second `GLTransaction` is created and the result says it was
  already posted
