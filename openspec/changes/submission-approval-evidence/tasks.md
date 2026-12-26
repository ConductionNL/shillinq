# Tasks: submission-approval-evidence

- [x] 1.1 design.md: the `approved` state and `approve` transition on both schemas, who writes `approvedBy`/`approvedAt`/`approvedAmount`, and the four-eyes decision
- [ ] 1.2 VatReturn and BcfClaim in `add-shillinq-bookkeeping-operations.json`: `approved` state, `approve` (controller only) and submit from `approved`, read-only approval fields; register version bumped
- [ ] 1.3 `VatSubmissionGuard` and `BcfSubmissionGuard`: allow an over-threshold submission only with `approvedAmount` equal to `amount`
- [ ] 1.4 Unit tests for both guards, one per scenario
- [ ] 1.5 `composer check:strict` on the touched files, `npm run check:registers`
