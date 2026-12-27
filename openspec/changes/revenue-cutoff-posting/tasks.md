# Tasks

- [x] 1. Decide the accounts and the entry shape: credit revenue, debit accrued revenue (REQ-IFRS15-003); rerun by reversal and fresh posting (REQ-IFRS15-007)
- [x] 2. Add the posting method to `RevenueRecognitionService` (`postCutoff`, through `RevenueCutoffBooking`)
- [x] 3. Call it from `SoftCloseExecutor::revenueCutoffStep()` and drop the skip
- [x] 4. Tests (`tests/Unit/Service/Revenue/RevenueCutoffPostingTest.php`, `SoftCloseExecutorTest`)
