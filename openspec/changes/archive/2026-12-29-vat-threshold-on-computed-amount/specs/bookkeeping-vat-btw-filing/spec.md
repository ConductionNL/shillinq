## MODIFIED Requirements

### Requirement: REQ-VBTW-006 — Submission gates SHALL consume OR's approval-workflow extension per ADR-022

The `draft → submitted` transition MUST declare
`x-openregister-lifecycle.requires.approval-workflow` with a policy
reference. The policy MAY route to a single approver (controller) or
to multiple approvers depending on administration policy. shillinq
MUST NOT author a custom approval table, queue, or notification
service — this is the ADR-022 anti-pattern.

The amount a return's `approvalThreshold` is judged on, and the amount an
approval records as `approvedAmount`, MUST be the payable amount the server
recomputes from the booked ledger lines of the return's administration and
period, never the `amount` an operator wrote. When that amount cannot be
computed, the submission and the approval MUST be refused.

#### Scenario: Submission without approval fails

- **GIVEN** a draft return whose administration policy requires
  approval
- **WHEN** the operator triggers `submit` before the controller has
  approved
- **THEN** the transition MUST fail with an "approval required"
  error surfaced by OR's approval-workflow engine.

#### Scenario: After approval, submission succeeds

- **GIVEN** the controller has approved the return via OR's
  approval-workflow UI
- **WHEN** the operator (or the workflow auto-trigger) triggers
  `submit`
- **THEN** the transition MUST succeed AND the audit trail MUST
  record both the approval event and the submission event.

#### Scenario: A lowered amount does not skip the approval

- **GIVEN** a VatReturn whose ledger lines total 8000, with `approvalThreshold` 5000
- **AND** the operator wrote `amount` 4000
- **WHEN** the operator submits it
- **THEN** the submission MUST be refused until a controller approves the return for 8000

#### Scenario: The computed amount is what an approval records

- **GIVEN** a controller approves that return
- **THEN** `approvedAmount` MUST be the computed 8000, not the written amount
