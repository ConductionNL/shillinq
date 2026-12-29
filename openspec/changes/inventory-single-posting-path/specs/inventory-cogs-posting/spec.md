## MODIFIED Requirements

### REQ-CG-002: The system SHALL auto-post a COGS + Inventory Asset GLTransaction on every sale/dispatch event

When an issue `StockMove` reaches `posted` and its valuation yields a positive
cost, `StockMoveTransitionedListener` SHALL call
`CogsPosterService::postCogs()`, which is the only path that books a sale
dispatch. It SHALL materialise exactly one balanced `GLTransaction` with two
`GLLine` rows: a debit on the cost-of-goods account and a credit on the
inventory account, both for the computed cost. The transaction number SHALL be
`COGS-<year>-<movementNumber or id>`.

When the accounts are not configured, no transaction SHALL be written, a
warning SHALL be logged and the `InventoryValuation` SHALL be marked
`adjusted` with `pendingCogs: true`. A non-positive cost SHALL post nothing.

When a `GLTransaction` with that transaction number already exists in the
administration, the service SHALL write nothing and SHALL return
`posted: false, alreadyPosted: true` with the existing transaction.

No lifecycle transition on `InventoryValuation` SHALL post a sale dispatch.

#### Scenario: One posting path per movement

- **GIVEN** an issue `StockMove` with a positive cost and configured accounts
- **WHEN** the movement is posted
- **THEN** exactly one `GLTransaction` is created for it, debiting the
  cost-of-goods account and crediting the inventory account
- **AND** a second post of the same movement creates no second transaction

#### Scenario: Posting skipped when accounts are not configured

@e2e exclude covered by tests/Unit/Service/CogsPosterServiceTest.php::testMissingAccountsAdjustsValuationAndWarns (phpunit)

- **GIVEN** no cost-of-goods or inventory account in the app configuration
- **WHEN** an issue `StockMove` is posted
- **THEN** no `GLTransaction` is created, a warning is logged and the
  valuation is marked `adjusted` with `pendingCogs: true`

### REQ-CG-003: The system SHALL auto-post an Inventory Asset + GR/IR GLTransaction on every goods receipt event

When a goods receipt note is accepted, `GRIRClearingService` SHALL be the only
path that books the receipt. For each accepted line it SHALL materialise
exactly one balanced `GLTransaction`: a debit on the purchase-order line's
account and a credit on the GR/IR clearing account, for the accepted quantity
times the unit price. The transaction number SHALL be
`GRIR-<grnNumber>-<line id>`. The GR/IR balance SHALL be settled by the
matched supplier invoice.

When a `GLTransaction` with that transaction number already exists in the
administration, the service SHALL write nothing and SHALL return
`posted: false, alreadyPosted: true` with the existing transaction.

#### Scenario: A goods receipt posts once

@e2e exclude covered by tests/Unit/Service/SinglePostingPathTest.php::testAGoodsReceiptPostsOnce (phpunit)

- **GIVEN** an accepted goods receipt line against a purchase-order line with
  an account and a unit price, and a configured GR/IR clearing account
- **WHEN** the receipt is posted
- **THEN** exactly one balanced `GLTransaction` is created for the line
- **AND** a second post of the same line creates no second transaction

### REQ-CG-004: The system SHALL auto-post an Inventory Adjustment + Inventory Asset GLTransaction on every count-variance event

When a cycle count is reconciled, `CycleCountService` SHALL turn each line
with a non-zero variance into a `StockMove`: a receipt for more stock than the
book, an issue for less. An issue move SHALL post through the same path as a
sale dispatch (REQ-CG-002). A line that already has its move SHALL be skipped,
and a zero variance SHALL create no move and no posting.

#### Scenario: A count variance posts once

@e2e exclude covered by tests/Unit/Service/SinglePostingPathTest.php::testACountVariancePostsOnce (phpunit)

- **GIVEN** a reconciled count line with a negative variance and a positive
  cost
- **WHEN** its issue move is posted
- **THEN** exactly one `GLTransaction` is created for the move
- **AND** posting the same move again creates no second transaction

#### Scenario: Zero variance produces no GL entry

@e2e exclude covered by tests/Unit/Service/CycleCountServiceTest.php::testEmitAdjustmentsSkipsAZeroVarianceLine (phpunit)

- **GIVEN** a count line whose counted quantity equals the book quantity
- **WHEN** the count is reconciled
- **THEN** no `StockMove` and no `GLTransaction` are created
