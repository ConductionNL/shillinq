# Proposal: vat-threshold-on-computed-amount

## Why

A VatReturn is submitted without approval when its `amount` is at or below its `approvalThreshold`. The guard judged the `amount` the client wrote, so an operator could lower it below the threshold and submit without a controller's approval. BcfClaim already judges the total the server recomputes from the ledger (submission-approval-evidence); VatReturn did not.

## What changes

- `VATReturnService::payableOf()` recomputes a return's payable amount from the booked ledger lines of its administration and period (the same derivation a prepared return uses).
- `VatSubmissionGuard` judges the threshold on that amount, and refuses when it cannot be computed.
- `SubmissionApprovalListener` stamps `approvedAmount` with that amount when a controller approves, and refuses the approval when it cannot be computed.
- Not changed: BcfClaim, which already recomputes its total.

Source: ConductionNL/shillinq#4332, found in the review of #4318.
