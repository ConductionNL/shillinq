# bookkeeping-vat-btw-filing: delta for submission-approval-evidence

## MODIFIED Requirements

### Requirement: REQ-VBTW-006 — Submission gates SHALL consume OR's approval-workflow extension per ADR-022

A VatReturn whose `amount` exceeds its `approvalThreshold` SHALL be submitted only after a controller approved it through the `approve` transition, which records `approvedBy`, `approvedAt` and `approvedAmount`. The submission SHALL be refused when `approvedAmount` differs from the current `amount`. A return at or below its threshold, or without a threshold, SHALL be submitted from draft without an approval.

#### Scenario: An approved return above the threshold is submitted

- GIVEN a VatReturn with `amount` 8000 and `approvalThreshold` 5000
- AND a controller approved it, recording `approvedAmount` 8000
- WHEN the operator submits it
- THEN it moves to `submitted`

#### Scenario: An unapproved return above the threshold stays in draft

- GIVEN a VatReturn in draft with `amount` 8000 and `approvalThreshold` 5000
- WHEN the operator submits it
- THEN the transition is refused and the return stays in draft

#### Scenario: Below the threshold nothing changes

- GIVEN a VatReturn in draft with `amount` 1000 and `approvalThreshold` 5000, or with no threshold
- WHEN the operator submits it
- THEN it moves to `submitted` without an approval

#### Scenario: An amount changed after approval needs a new approval

- GIVEN an approved VatReturn with `approvedAmount` 8000 whose `amount` is now 8500
- WHEN the operator submits it
- THEN the transition is refused until it is approved again

#### Scenario: Reopening clears the approval

- GIVEN an approved VatReturn with `approvedAmount` 8000 whose `amount` is now 8500
- WHEN the operator reopens it
- THEN it is back in draft without `approvedBy`, `approvedAt` and `approvedAmount`, and a controller can approve it again

#### Scenario: The preparer cannot approve

- GIVEN a VatReturn in draft above its threshold, prepared by Fenna
- WHEN Fenna, who is also a controller, approves it
- THEN the approval is refused, and a different controller must approve it
