# Tasks: ledger-booking-types

- [x] 1. `BookingType` (seven types, main side, line side, carries VAT) and `BookingJournal` (booking plus VAT codes to balanced journal lines, generated VAT line, credit-note flip), in cents.
- [x] 2. `JournalBalance` and `UnbalancedJournalException`: an entry whose debit and credit totals differ is refused.
- [x] 3. Unit tests for every booking type, including and excluding VAT, a credit note, reverse charge, and an unbalanced memorial.
- [x] 4. Register fragment: `VatCode` schema and the Dutch default VAT codes as seed configuration; journal lines gain `ledgerId`. `VatCodeTable` turns the codes into what `BookingJournal` reads and lists unlinked codes (design D7).
- [ ] 5. Import: staged accounting-source batches post as journal entries through `BookingJournal`, idempotent per sourceRef; `unbalanced-mutation` stays a finding.
  - [x] 5.1 shillinq posts a staged transaction's `booking` block (REQ-LBT-007): `StagedBookings`, `LedgerAccountIndex`, `ImportBookingEntries`, wired into `ImportPosting`.
  - [ ] 5.2 The source mapping emits the `booking` block on each mutation (integriq package), with VAT codes mapped onto shillinq's codes.
  - [x] 5.3 Reversing a batch also reverses its booking entries, each with its own reversing entry.
- [x] 6. Ledger codes shared by more than one ledger are reported as `ledger-code-not-unique`.
- [x] 7. Read-only reconciliation: per ledger and per year, derived balance against the source balance, table of differences.
  - [x] 7.1 `LedgerYearReconciliation`: the table, explained by findings naming the ledger, and `proven` (REQ-LBT-006).
  - [x] 7.2 Feed it: journal lines from the posted entries and the source's balances by ledger identity (today `AccountingSourceReader::readBalances` answers them by code), behind a read-only command the coordinator runs on :8080.
    - [x] 7.2a `SourceBalances::byIdentity`: the source's balances by code keyed by ledger identity; a code two ledgers share is a `balance-code-not-unique` finding naming both (so their rows are explained, not matched by luck), a code no ledger carries is `balance-ledger-unknown`.
    - [x] 7.2b The read-only command (`occ shillinq:ledger:reconcile-source <batchId> [--connection=]`, `SourceLedgerReconciliation`, `ImportBatchEntries`, `PostedBookingLines`): posted entries' lines plus `readBalances` per year through `SourceBalances` into `LedgerYearReconciliation`. The source also answers its balances as items (`balanceItems`: `ledgerRef` when it names the ledger, `code`, `balance`; integriq `eboekhouden-balances` 0.2.0), and `SourceBalances::fromAnswer` keys an item that names its ledger directly, so two ledgers sharing a code keep both balances; items without a reference are summed per code and joined as before.
- [ ] 8. Native bookings (invoices, payments, expense claims) use the same booking types and VAT codes.
