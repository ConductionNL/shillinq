# Tasks: submission-approval-evidence

- [x] 1.1 design.md: the `approved` state and `approve` transition on both schemas, who writes `approvedBy`/`approvedAt`/`approvedAmount`, and the four-eyes decision
- [x] 1.2 VatReturn and BcfClaim in `add-shillinq-bookkeeping-operations.json`: `approved` state, `approve` (controller only) and submit from `approved`, read-only approval fields; register version bumped
- [x] 1.3 `VatSubmissionGuard` and `BcfSubmissionGuard`: allow an over-threshold submission only with `approvedAmount` equal to `amount`
- [x] 1.4 Unit tests for both guards, one per scenario
- [x] 1.4b Four eyes on `approve`: `FourEyesSubmissionGuard` (design D4)
- [x] 1.5 `composer check:strict` on the touched files, `npm run check:registers`
- [x] 1.6 `reopen` from approved to draft clears the approval, so an amount changed after approval can be approved again
