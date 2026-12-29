# schema-authorization Specification

## Purpose
Every shillinq schema states who may read and change its records in an OpenRegister `authorization` block, the only access rule OpenRegister enforces, so ledger, bank, payment and payroll data are closed to users outside the matching `shillinq_*` group.

## Requirements

### Requirement: Every schema declares an enforced authorization block
Each shillinq schema MUST declare an OpenRegister `authorization` block, and MUST NOT declare
`x-openregister-rbac` or a transition `x-rbac-role`.

#### Scenario: A user without the role reads nothing
<!-- @e2e exclude covered in part by tests/Unit/Settings/EveryShippedSchemaAuthorizedTest.php::testNoSchemaIsOpenToAUserWithoutARole (phpunit: every shipped schema, fragments merged, declares an authorization block with no public access and read grants only to shillinq_ groups, apart from a pinned list of schemas without a read grant) and ::testNoTransitionReliesOnADroppedRoleKey (no transition carries x-rbac-role). Not asserted: that a PaymentRun list through the OpenRegister object API is empty for a user in no shillinq_ group, which needs a running OpenRegister that enforces the block. -->

- GIVEN a logged-in user who is in no `shillinq_*` role group
- WHEN they list `PaymentRun` objects through the OpenRegister object API
- THEN the list is empty

### Requirement: Money controls are enforced on the server
Payment runs, payment blocks, purchase orders, supplier invoices, three-way-match exceptions and report
schedules MUST enforce their state rules on the save path, whatever client writes them.

#### Scenario: An approved run cannot be edited
@e2e exclude covered by tests/Unit/Security/PaymentControlsTest.php::testApprovedRunLinesCannotChange (phpunit)
- GIVEN a payment run in state `approved`
- WHEN a user changes a payment line's IBAN or amount
- THEN the save is refused

#### Scenario: Releasing a payment block needs a role and a reason
@e2e exclude covered by tests/Unit/Listener/PaymentBlockReleaseListenerTest.php::testABookkeeperCannotReleaseABlock, testAReleaseWithoutAReasonIsRefused and testAReleaseThatDropsTheBlockReasonIsRefused (phpunit)
- GIVEN a blocked AP transaction
- WHEN a bookkeeper without the controller or treasurer role, or without a release reason, clears the block
- THEN the save is refused and the block reason is kept

#### Scenario: A patched approval is refused
@e2e exclude covered in part by tests/Unit/Security/PaymentControlsTest.php::testReconcileOnlyUnderTheCamtGrant (phpunit: an exported run reaches reconciled only under the CAMT grant) and tests/Unit/Security/PurchasingGuardsTest.php::testInvoiceLeavesExceptionOnlyUnderTheAcceptanceGrant (phpunit: an invoice leaves exception only under the acceptance grant). Not asserted: a purchase order patched from draft to approved, because the `approve` transition of PurchaseOrder declares no guard and its approval runs on OpenRegister's approval chain (PurchaseOrderDecisionLockListener only protects the chain history), and the refusal through the live object API
- GIVEN a purchase order in `draft`, a supplier invoice in `exception`, or a payment run in `exported`
- WHEN a user patches its state to `approved`, `approved` or `reconciled` through the object API
- THEN the transition is refused, because only the approval, exception and CAMT reconciliation services may make it
