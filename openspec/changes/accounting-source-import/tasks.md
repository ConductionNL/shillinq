# Tasks: accounting-source-import

## 1. Batch kind

- [x] 1.1 `sourceKind`, `connection` and period fields on ImportBatch. Verify: schema PHPUnit and the register golden test.
  - 19 Dec 2026: `sourceKind` (`file` | `accounting-source`, default `file`), `sourceConnection`, `periodFrom`, `periodTo` in `lib/Settings/register.d/administration-import-migration.json`; titles and descriptions in `l10n/source/en.json` and `nl.json` (schema-l10n ratchet unchanged at its baseline).
- [ ] 1.2 Read the staged structure from integriq's accounting source in `ImportPipelineService`. Verify: PHPUnit for REQ-AIM-011 with a fake source. Waits on integriq `accounting-source-eboekhouden` task 2.1.

## 2. Idempotency

- [ ] 2.1 `sourceRef` plus content hash on posted records; skip and report in `ImportPosting`. Verify: PHPUnit for both REQ-AIM-012 scenarios.

## 3. Reconciliation

- [ ] 3.1 Draw the reconciliation board on identity.conduction.nl/screens. Verify: board link here.
- [ ] 3.2 `ReconciliationService` and its screen. Verify: PHPUnit for the difference rules, then Playwright against a fake source.

## 4. Close out

- [ ] 4.1 Strings in every shipped locale. Verify: the l10n checks.
- [ ] 4.2 Archive. Verify: `openspec validate accounting-source-import --strict`.
