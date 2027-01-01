# Tasks: inventory-single-posting-path

- [x] 1. Remove the dead declarative path: `postCOGS`, `postReceipt` and `postVariance` were already gone from `lib/Settings/register.d/inventory-cogs-posting.json` (ledger-posting-path, 29 Sep 2026); delete the guard nothing calls, `lib/Lifecycle/InventoryPostingGuard.php`, with its two test classes and golden fixture. `InventoryGLConfig` stays.
- [x] 2. Make a second post of the same movement a no-op: `PostedTransactionLookup` finds the transaction already written under the movement's deterministic transaction number, and `CogsPosterService` and `GRIRClearingService` ask it before they write.
- [x] 3. Unit tests: each movement kind (sale dispatch, goods receipt, count variance) posts once with one transaction, and posting it again creates no second one.
- [x] 4. Record the choice and its reason in design.md, and describe the one path in the spec deltas.
