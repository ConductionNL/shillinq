---
kind: code
depends_on: []
---

# Proposal: accounting-source-import

## Summary

For a parallel-run period shillinq follows a live book in another accounting package instead of importing it once. integriq's change `accounting-source-eboekhouden` (ConductionNL/integriq) adds a read-only accounting source that delivers the same normalised structure `AuditfileParser` produces. This change lets an import batch take its staged structure from that source, keeps re-pulls idempotent, and adds the reconciliation report the parallel run is judged by.

## Why

- Ruben van der Linde, 19 Dec 2026: Conduction's books move from e-Boekhouden.nl to shillinq with a live connector for a parallel-run period.
- ADR-022 and integriq's `saas-productivity-connectors`: shillinq consumes the accounting bridge by slug and carries no HTTP client to the vendor.

## What Changes

- **ImportBatch** gains `sourceKind` (`file` | `accounting-source`, default `file`) and, for an accounting source, the integriq connection slug and the period range. `sourceSystem` keeps its existing values.
- **The pipeline** reads the staged structure from the accounting source instead of a file. Profiles, mapping (REQ-AIM-004), dry-run and posting are unchanged; the XAF route stays the way to take the opening balance.
- **Idempotency**: every staged record carries integriq's `sourceRef`; posting skips a record whose `sourceRef` is already booked with the same content hash, and reports one whose hash changed.
- **Reconciliation report**: a trial balance per period, the source's balances against shillinq's, per ledger code, with the difference. A board for it is drawn before the screen is built.

## Capabilities

### Modified Capabilities

- `administration-import-migration`

## Impact

- `ImportBatch` schema in `lib/Settings/shillinq_register.json`, `ImportPipelineService`, `ImportPosting`, a new `ReconciliationService` and its screen.
- Depends on integriq's accounting-source contract; until that ships the batch kind is hidden.
