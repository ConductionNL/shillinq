# Proposal: submission-approval-evidence

## Why

A VatReturn or BcfClaim above its administration's `approvalThreshold` can never be submitted. `VatSubmissionGuard::requireApproval` and `BcfSubmissionGuard::requireApproval` allow `submit` only when `amount <= approvalThreshold`, and neither schema can record that someone approved the return. That was the safe interim fix from shillinq#425; once a threshold is set, every larger return stays in draft for good (shillinq#1101, story shillinq#4316).

## What changes

- VatReturn and BcfClaim get an `approved` state, reached from `draft` through an `approve` transition that only a controller may take (ADR-023 action authorization), as the PaymentRun already does.
- On approval the server writes `approvedBy`, `approvedAt` and `approvedAmount` (read-only fields).
- A return or claim above its threshold is submitted from `approved`; the guard allows it only when `approvedAmount` equals the current `amount`, so a change after approval needs a new approval.
- At or below the threshold, or with no threshold, `submit` from `draft` works as today.

## Out of scope

- Who counts as the preparer for a four-eyes rule. The design recommends that the approver differs from the preparer, as `FourEyesPaymentRunGuard` derives it from the audit trail; design.md decides.

## Impact

- `lib/Settings/register.d/add-shillinq-bookkeeping-operations.json` (both schemas, register version bump)
- `lib/Guard/VatSubmissionGuard.php`, `lib/Guard/BcfSubmissionGuard.php` and their unit tests
- Specs REQ-VBTW-006 and REQ-BCF-009
