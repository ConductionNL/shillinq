# Design: submission-approval-evidence

## Context

`submit` on VatReturn and BcfClaim names a guard that allows only `amount <= approvalThreshold` (BcfClaim: `totalClaimAmount`). Nothing records an approval, so a larger return can never leave draft. PaymentRun already solves the same problem: an `approve` transition that only a controller may take, approval fields the server writes, and a listener (`PaymentRunLockListener`) that refuses writes the lifecycle does not allow.

## Decisions

### D1. The approval is a state, taken by a controller

Both schemas get a state `approved` and a transition `approve` from `draft` to `approved`, with `authorization: [{"role": "controller"}]` (ADR-023). A second transition `submitApproved` goes from `approved` to `submitted`, with the same guard as `submit`. Being in `approved` is the evidence; no client-writable field can stand in for it.

### D2. The server writes the approval fields

`approvedBy`, `approvedAt` and `approvedAmount` are read-only. A listener on `ObjectUpdatingEvent` for the two schemas, in the shape of `PaymentRunLockListener`, stamps them when the state moves from `draft` to `approved` (the current user, the time, the amount) and clears them when `reopen` takes an approved object back to draft, and refuses a client write to them at any other moment.

### D3. The guard checks the recorded amount

`requireApproval()` allows a submission when there is no threshold, when the amount is at or below it, or when the server recorded an approval (`approvedBy` set) and `approvedAmount` equals the current amount. The guard judges the incoming data, whose state is already the target `submitted`, so it cannot read `approved` from the state; the server-only approval fields are the evidence instead. A change of amount after approval therefore needs a new approval: an operator takes it back to draft with `reopen` (approved to draft), which clears the three approval fields, and a controller approves it again. The listener carries the trust: no client can write the approval fields, and only `draft` to `approved` stamps them.

### D4. Four eyes

The approver differs from whoever prepared the return, derived from OpenRegister's audit trail and failing closed when the preparer cannot be determined. `FourEyesSubmissionGuard` extends `FourEyesPaymentRunGuard`, which now reads its refusals through `static::`, and only replaces those messages with words for a return or claim: the decision stays in one place. It occupies `approve`'s single `requires` slot.

## Risks

- A threshold is set per return today (`approvalThreshold` on the object). Moving it to the administration is out of scope; the guard keeps reading the object.
