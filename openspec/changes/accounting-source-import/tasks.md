# Tasks: accounting-source-import

## 1. Batch kind

- [x] 1.1 `sourceKind`, `connection` and period fields on ImportBatch. Verify: schema PHPUnit and the register golden test.
  - 19 Dec 2026: `sourceKind` (`file` | `accounting-source`, default `file`), `sourceConnection`, `periodFrom`, `periodTo` in `lib/Settings/register.d/administration-import-migration.json`; titles and descriptions in `l10n/source/en.json` and `nl.json` (schema-l10n ratchet unchanged at its baseline).
- [x] 1.2 Read the staged structure from integriq's accounting source in `ImportPipelineService`. Verify: PHPUnit for REQ-AIM-011 with a fake source. Waits on integriq `accounting-source-eboekhouden` task 2.1.
  - 19 Dec 2026: `AccountingSourceReader` dispatches integriq's `AccountingSourcePullRequestedEvent` (named by string, integriq `accounting-source-eboekhouden` task 2.5, REQ-ACS-006), reads page by page up to the source's `complete`, and returns the parser's structure (the mutations staged as one `accounting-source` journal, filtered to the batch period). `ImportPipelineService::stageBatch` uses it for `sourceKind: accounting-source`; a refused or absent command stages empty with an error finding. The `eboekhouden` connection is declared in `lib/Settings/connections.json` (linked through integriq's `eboekhouden` template). Tests: `AccountingSourceReaderTest`, `ConnectionsDeclarationTest`.

## 2. Idempotency

- [x] 2.1 `sourceRef` plus content hash on posted records; skip and report in `ImportPosting`. Verify: PHPUnit for both REQ-AIM-012 scenarios.
  - 19 Dec 2026: `SourceRefLedger` builds `<connection>:<kind>:<id>` references (only for `sourceKind: accounting-source`, so a file import is unchanged), stamps `sourceRef` and a key-order-independent SHA-256 `sourceHash` of the source record, and classifies a reference as new, booked or changed within the administration. `ImportPosting` skips a booked customer or opening entry (`postingRefs.alreadyBooked`, finding `already-booked`) and reports a changed one without overwriting it (`postingRefs.changedAtSource`, finding `changed-at-source`). Properties in `lib/Settings/register.d/zzzzz-accounting-source-refs.json` (CustomerMaster 0.9.0, JournalEntry 0.5.0), en/nl strings. Tests: `ImportPostingTest` (re-run, edited source, stamping, file import) and `SourceRefLedgerTest`.

## 3. Reconciliation

- [x] 3.1 Draw the reconciliation board on identity.conduction.nl/screens. Verify: board link here.
  - 19 Dec 2026: `shillinq/ShReconciliation`, https://identity.conduction.nl/screens/board.html?id=shillinq/ShReconciliation (design-system#1575).
- [x] 3.2 `ReconciliationService` and its screen. Verify: PHPUnit for the difference rules, then Playwright against a fake source.
  - 19 Dec 2026: `ReconciliationService` built (`reconcile()` per administration and fiscal period against the source's `balances`, compared in cents, debit positive; codes on one side only are listed, an unused account is not; reconciled only when every row is on both sides with 0.00), `ReconciliationServiceTest`. The basis is shillinq's period movement until the first recorded e-Boekhouden answer pins what `/v1/ledger/balances` reports for balance-sheet codes (integriq task 1.2). The screen waits on its board (3.1).
  - 19 Dec 2026: `GET /api/administrations/{administrationId}/accounting-source-reconciliation` (`AccountingSourceReconciliationController`, members only, masked 404 otherwise) reads the period's balances through `AccountingSourceReader::readBalances` (one pull past the last mutation, so no mutation page is read) and answers the rows, `reconciled` and the source's findings; a refused source is a 502. `AccountingSourceReconciliationControllerTest`. The screen `AccountingSourceReconciliation` (route `/import/accounting-source-reconciliation`, settings foldout) with vitest specs. Stays open for the Playwright run against a fake source; the "per period" overview of the board needs stored results and is not built.
  - 19 Dec 2026: `tests/e2e/accounting-source-reconciliation.spec.ts` passes both scenarios ("A reconciled period", "A drift is shown") on a Nextcloud 35 stack against a fake source. The app's OpenRegister client reads `/api/v1/objects/...`, so the spec's FiscalPeriod route matches the versioned path too. The "per period" overview stays out of this change.

## 4. Close out

- [x] 4.1 Strings in every shipped locale. Verify: the l10n checks.
  - 19 Dec 2026: the change's strings are in `en` and `nl`, shillinq's required locales (`test:l10n-parity` requires nl; the other locales are largely untranslated on main and fall back to English). `test:l10n`, `test:l10n-parity`, `check:l10n-js`, `check:backend-l10n` and `test:l10n-dutch-tokens` pass; the schema-l10n baseline is lowered by one.
- [ ] 4.2 Archive. Verify: `openspec validate accounting-source-import --strict`.
