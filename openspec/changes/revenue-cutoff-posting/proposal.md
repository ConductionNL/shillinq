# Revenue cut-off posting

## Why

The nightly soft close lists its revenue cut-off step as skipped, because `RevenueRecognitionService`
only computed recognition and had no method that posts it (ConductionNL/shillinq#4330, #4367). A period
therefore closed without its recognised recurring revenue in the ledger.

## What changes

- `RevenueRecognitionService::postCutoff()` posts one administration's recognised recurring revenue of a
  yyyy-mm period: debit the accrued-revenue account, credit the revenue account (REQ-IFRS15-003), dated on
  the period's last day.
- The posting is idempotent the REQ-IFRS15-007 way: every entry names the administration and period in its
  `sourceDocumentUri`. A rerun with the same amount posts nothing; a changed amount reverses what the period
  carries and posts the new amount fresh.
- The two accounts come from app config (`revenueCutoffAccruedRevenueAccount`, `revenueCutoffRevenueAccount`).
  Without them the step is reported as skipped with that reason, never counted as done.
- `SoftCloseExecutor`'s revenue-cutoff step calls `postCutoff()` and reports the entries in `revenuePostings`.

## Impact

- New: `lib/Service/Revenue/RevenueCutoffBooking.php`, `lib/Service/Revenue/RevenueCutoff.php`.
- Changed: `RevenueRecognitionService` (and its interface), `SoftCloseExecutor`.
- No schema change: the entries are ordinary `JournalEntry` objects posted through `postDirect`.
