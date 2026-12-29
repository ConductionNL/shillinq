# procurement-governance Specification

**Status**: done
**Scope**: shillinq
**OpenSpec changes**:
- procurement-governance (2026-07-15, archived)

## Purpose

Dispositions the ten homeless procurement-governance slugs that were orphaned
when the standalone `purchaseq` app was retired (purchaseq#5). Per the owner
directive — **drop, or abstract to generic English functionality; never rebuild
bespoke Dutch procurement jargon** — the nine remaining slugs resolve to two
generic, jurisdiction-neutral controls built here, five drops, and two already
covered by existing `shillinq` capabilities (the tenth, requisition, shipped in
`purchase-requisition`). See
`openspec/changes/archive/2026-07-15-procurement-governance/design.md` for the
full decision table and rationale.

The two built controls are:

- **Supplier qualification** — a `SupplierQualification` record gates a
  supplier's first `PurchaseOrder`: it must be `qualified` with every required
  document provided and unexpired, enforced by `SupplierQualificationGuard`
  behind the default-OFF policy `require_supplier_qualification_for_po`;
  registration rejects a duplicate supplier on tax-id or IBAN.
- **Framework agreement** — a `FrameworkAgreement` carries a spend ceiling that
  `PurchaseOrder` call-offs draw down against; `FrameworkAgreementDrawdownGuard`
  blocks a call-off past the remaining ceiling and the drawdown is recorded on
  success.

Both consume OpenRegister abstractions (ADR-022) and reuse the existing
`PurchaseOrderService` without re-implementing business logic (ADR-031).

## Requirements

### Requirement: REQ-PG-001: The nine remaining homeless purchaseq slugs MUST be dispositioned as generic-abstraction, drop, or already-covered

The change MUST NOT introduce any bespoke Dutch-jurisdiction procurement-policy
feature. Each of the nine remaining `purchaseq#5` slugs MUST be either abstracted
to a generic, English-named, jurisdiction-neutral capability, dropped with a
rationale, or recorded as already-covered by an existing `shillinq` capability.
The disposition MUST be recorded in `design.md` and mirrored to `purchaseq#5`.

#### Scenario: Decision table dispositions all ten slugs
@e2e exclude covered by tests/Unit/Docs/ProcurementGovernanceScopeTest.php::testTheDecisionTableDispositionsAllTenSlugs and ::testOnlySupplierOnboardingAndTheFrameworkAgreementAreBuilt (phpunit): the archived design lists ten slugs, each with a disposition, and only the two build rows are marked build
- **GIVEN** `openspec/changes/archive/2026-07-15-procurement-governance/design.md`
- **WHEN** its decision table is read
- **THEN** all ten slugs appear, each marked build / drop / already-covered / already-shipped, and only `supplier-onboarding` and `raamovereenkomst` are marked build

#### Scenario: No jurisdiction-locked policy feature is built
@e2e exclude covered by tests/Unit/Docs/ProcurementGovernanceScopeTest.php::testNoJurisdictionLockedScreeningCapabilityIsBuilt (phpunit): no file under lib/ or src/ and no schema in lib/Settings/register.d/ is named after a BIBOB, MVI-SROI or WNRA screening
- **GIVEN** the change's `lib/` additions
- **WHEN** the shipped schemas and services are inspected
- **THEN** there is no BIBOB, MVI-SROI, or inhuur-derden/WNRA/WNT screening capability

### Requirement: REQ-PG-002: A supplier that is not qualified MUST be blocked from a PurchaseOrder when supplier-qualification enforcement is enabled

`SupplierQualificationGuard::assertQualifiedForPo()` MUST fail-closed: when the
policy `require_supplier_qualification_for_po` is enabled and the supplier has no
`qualified` `SupplierQualification` record, or has a required document that is
absent or expired, `PurchaseOrderService::createPurchaseOrder()` MUST throw and
persist no PurchaseOrder. When the policy is disabled the gate MUST be inert.

#### Scenario: First PO to an unqualified supplier is blocked
@e2e exclude covered by tests/Unit/Service/PurchaseOrderGovernanceGuardTest.php::testFirstPoToUnqualifiedSupplierIsBlocked (phpunit)
- **GIVEN** `require_supplier_qualification_for_po` enabled and a supplier with a `draft` qualification whose ISO certificate is expired
- **WHEN** `createPurchaseOrder()` is called for that supplier
- **THEN** a RuntimeException is thrown and no PurchaseOrder is persisted

#### Scenario: PO to a fully qualified supplier proceeds
@e2e exclude covered by tests/Unit/Service/PurchaseOrderGovernanceGuardTest.php::testPoToAFullyQualifiedSupplierProceeds (phpunit)
- **GIVEN** a supplier with a `qualified` record and all required documents unexpired
- **WHEN** `createPurchaseOrder()` is called
- **THEN** the PurchaseOrder is created

### Requirement: REQ-PG-003: A duplicate supplier MUST be rejected on tax-id or IBAN at registration

`SupplierQualificationService::registerSupplier()` MUST reject registration when
a `SupplierQualification` with the same `taxId` **or** the same `iban` already
exists in the administration.

#### Scenario: Duplicate tax-id is rejected
@e2e exclude covered by tests/Unit/Service/SupplierQualificationServiceTest.php::testDuplicateTaxIdIsRejected (phpunit)
- **GIVEN** an existing qualification with `taxId` `NL001234567B01`
- **WHEN** `registerSupplier()` is called with the same `taxId`
- **THEN** a RuntimeException is thrown and no second record is persisted

### Requirement: REQ-PG-004: A framework-agreement call-off exceeding the ceiling MUST be blocked

`FrameworkAgreementDrawdownGuard::assertWithinCeiling()` MUST fail-closed: when a
PurchaseOrder carries a `frameworkAgreementId`, `createPurchaseOrder()` MUST throw
and persist no PurchaseOrder if `drawnAmount + poTotal > ceilingAmount`, or the
agreement is not `active`, or the order date is outside `validFrom`/`validUntil`.
A call-off within the remaining ceiling MUST increment `drawnAmount`.

#### Scenario: Call-off past the remaining ceiling is blocked
@e2e exclude covered by tests/Unit/Service/PurchaseOrderGovernanceGuardTest.php::testCallOffExceedingCeilingIsBlocked (phpunit)
- **GIVEN** an `active` FrameworkAgreement with `ceilingAmount` 5 000 000 cents and `drawnAmount` 4 800 000 cents
- **WHEN** `createPurchaseOrder()` is called with that `frameworkAgreementId` and a 300 000-cent total
- **THEN** a RuntimeException is thrown and no PurchaseOrder is persisted

#### Scenario: Call-off within the remaining ceiling draws down
@e2e exclude covered by tests/Unit/Service/PurchaseOrderGovernanceGuardTest.php::testWithinCeilingCallOffCreatesPoAndDrawsDown (phpunit)
- **GIVEN** the same agreement
- **WHEN** a 100 000-cent call-off is recorded
- **THEN** `drawnAmount` becomes 4 900 000 cents

### Requirement: A purchase order is drawn against a framework agreement at its agreed prices (REQ-PG-005)

The purchase order form SHALL let a buyer pick an active framework agreement of the supplier. Lines for items on the agreement SHALL take the agreed price, and the order SHALL count against the agreement's ceiling.

#### Scenario: A call-off takes the agreed price
@e2e exclude covered by tests/Unit/Service/PurchaseOrderServiceTest.php::testACallOffTakesTheAgreedPriceAndDrawsTheCeilingDown (phpunit): an order line for a product on the agreement takes the agreed unit price whatever the buyer typed, and the drawn amount rises by the agreed total, leaving 9,160 of the ceiling free in the spec's example

- **GIVEN** an agreement with a supplier at EUR 42 per box of paper and EUR 10,000 left under the ceiling
- **WHEN** a buyer orders 20 boxes against the agreement
- **THEN** the line price is EUR 42 and the agreement shows EUR 9,160 left
