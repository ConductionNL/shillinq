# Tasks: vat-threshold-on-computed-amount

- [x] 1.1 `VATReturnService::payableOf()` recomputes the payable amount from the ledger lines of the return's period.
- [x] 1.2 `VatSubmissionGuard` judges the threshold on that amount and refuses when it cannot be computed.
- [x] 1.3 `SubmissionApprovalListener` stamps `approvedAmount` with it and refuses an approval without one.
- [x] 2.1 Unit tests for the guard, the stamp and `payableOf()`.
- [ ] 3.1 Archive this change after the merge.
