# bookkeeping-single-audit-eu-fondsen Specification

## Purpose

EU fund spending is declared with its evidence. From shillinq matrix rows `pub-subsidies`, `pub-sisa`, `pub-eu-funds`.

## Requirements

### Requirement: A declaration bundles eligible expenditure with evidence (REQ-EUF-012)

The app SHALL propose, for an EU project and a period, a declaration of the eligible expenditures that carry certified evidence, with the EU share, and SHALL list every left-out expenditure with the reason.

#### Scenario: A project leader proposes the quarterly declaration

- GIVEN three eligible expenditures in the quarter, one without a certified supporting document
- WHEN the project leader proposes a declaration on the EU project page
- THEN a draft declaration holds two expenditures with their total and EU share
- AND the third is listed as left out because its evidence is missing

### Requirement: Submitting a declaration submits its expenditures (REQ-EUF-013)

The app SHALL submit every expenditure in a declaration when the declaration is submitted.

#### Scenario: A project leader submits the declaration

- GIVEN a draft declaration with two expenditures
- WHEN the project leader submits it
- THEN the declaration and both expenditures show state submitted

### Requirement: An irregularity at or above the reporting threshold needs an external reference (REQ-EUF-007)

The system SHALL record an irregularity on an EU-funded project with its
source, nature, amount concerned and recovery amount. When the amount
concerned reaches the reporting threshold (EUR 10,000 by default, set in
the app configuration), the irregularity SHALL NOT escalate until it
carries the reference of the external report. While it is open, the system
SHALL refuse new declarations on the projects it concerns.

#### Scenario: Double funding above the threshold blocks the project

- **GIVEN** the same EUR 15,400 invoice is declared under two funds
- **WHEN** a controller records an irregularity of nature double funding
- **THEN** escalation asks for the external report reference and a recovery amount
- **AND** a new declaration on either project is refused until the correction is booked

#### Scenario: A small irregularity escalates without a reference
@e2e exclude covered by tests/Unit/Lifecycle/EuFondsenGuardsTest.php::testIrregularityBelowThresholdEscalatesUnconditionally (phpunit; an irregularity below the threshold escalates with no external report reference; the test uses EUR 4,200, the scenario's EUR 2,000 sits under the same threshold)

- **GIVEN** an irregularity of EUR 2,000
- **WHEN** the controller escalates it
- **THEN** it escalates without an external report reference

### Requirement: An EU project records its fund configuration (REQ-EUF-001)

The register SHALL declare an `EuProject` schema with the required fields
`administrationId`, `cciNumber`, `fonds` (ERDF, ESF+, JTF, RRF, AMIF, ISF, BMVI, EMFAF),
`programmeName`, `beneficiaryOrganization`, `managingAuthority`, `euCoFundingRate`,
`totalEligibleBudget`, `startDate`, `endDate`, `projectStatus` and `state`, and the
optional priority axis, specific objective, intervention field, national co-funding,
beneficiary type (central government, decentral government, education, private party),
partners, intermediate body and EU contribution. Its lifecycle runs from
`in_voorbereiding` to `uitvoering` (start), `afgerond_in_audit` (complete) and
`gesloten` (close), or to `ingetrokken` (withdraw) before it starts; records are kept
15 years (art 82 CPR). Only an EU project leader MAY create a project; project leaders
and controllers MAY update it; auditors only read it. The EU projects page
(`/eu-fondsen/projecten`) lists CCI number, programme, fund, beneficiary, eligible budget
and status.

#### Scenario: A project leader sets up an ERDF project
@e2e exclude covered by tests/Unit/Service/EuFondsenScenarioTest.php::testAProjectLeaderSetsUpAnErdfProject (phpunit); the register declaration is what the scenario asserts, no screen of its own

- GIVEN a user with the EU project leader role
- WHEN they create project `2021NL16RFPR007` with fund ERDF, a co-funding rate of 40% and an eligible period
- THEN the project is stored in state `in_voorbereiding`
- AND starting it moves it to `uitvoering`
- AND an auditor can read it but not change it

### Requirement: A segregated EU ledger closes only when it reconciles (REQ-EUF-002)

The register SHALL declare a `SegregatedLedger` per EU project with its dedicated
account range, suspense account, regular GL balance, EU administration balance,
reconciliation variance and reconciliation status (`draft`, `reconciled`, `locked`). The
`close` transition SHALL be refused unless the reconciliation variance is zero to the
cent, or, when no variance is stored, the regular GL balance equals the EU
administration balance to the cent. Any error in the check refuses the close.

#### Scenario: A ledger with a variance stays open
@e2e exclude covered by tests/Unit/Lifecycle/EuFondsenGuardsTest.php::testUnreconciledLedgerCannotClose and tests/Unit/Lifecycle/EuFondsenGuardsTest.php::testReconciledLedgerCanClose (phpunit; a ledger with a variance of 12.50 cannot close, one at 0.00 can). Not asserted: the ledger staying `active`, which is the engine's refusal

- GIVEN a segregated ledger with a reconciliation variance of 0.01
- WHEN a controller closes it
- THEN the close is refused and the ledger stays `active`
- AND with the variance at 0.00 the close succeeds

### Requirement: Quarterly declaration totals are a declarative aggregation (REQ-EUF-003)

`EuExpenditure` SHALL declare an `x-openregister-aggregations` entry
`declarationTotals` grouped by `declarationPeriod` and `costCategory`, summing
`grossAmount`, `declaredAmount` and `euCoFundingAmount`. The Claims page
(`/eu-fondsen/declaraties`) lists project, cost category, gross amount, VAT treatment,
declared amount, declaration period and status.

#### Scenario: A quarter's totals per cost category

- GIVEN two personnel expenditures of 10,000.00 and 8,000.00 and one external-services expenditure of 12,500.00 in declaration period `2026-Q4`
- WHEN `declarationTotals` is read
- THEN personnel totals 18,000.00 gross and external services 12,500.00 for `2026-Q4`

### Requirement: An expenditure is submitted only with its evidence (REQ-EUF-004)

The register SHALL declare a `SupportingDocument` schema (document type, source URI,
SHA-256 hash, signature, retention date, access level, certified-copy status) whose
`certify` transition SHALL be refused unless `sha256Hash` is 64 hexadecimal characters.
The `submit` transition of an `EuExpenditure` SHALL be refused until a document of every
required type for its cost category is linked to it. The required types come from the
`evidenceRequired` map of an active `EligibilityRule` for the project's fund, or else
from the defaults: personnel needs contract, salary specification and timesheet; capital
needs invoice and proof of payment; external services need contract, invoice and proof
of payment; travel needs invoice and attendance list; indirect costs need none. Any
error in the check refuses the transition.

#### Scenario: A personnel expenditure waits for its timesheet
@e2e exclude covered by tests/Unit/Lifecycle/EuExpenditureGuardTest.php::testAPersonnelExpenditureWaitsForItsTimesheet (phpunit)

- GIVEN a declared personnel expenditure of 18,000.00 with a contract and a salary specification linked
- WHEN the controller submits it
- THEN the submit is refused
- AND after a timesheet is linked the submit succeeds

#### Scenario: A document without a valid hash cannot be certified

- GIVEN a supporting document whose `sha256Hash` is empty
- WHEN it is certified
- THEN the certification is refused

@e2e exclude covered by tests/Unit/Lifecycle/EuFondsenGuardsTest.php::testDocumentWithoutHashCannotCertify (phpunit)

### Requirement: A procurement-bound expenditure needs its procurement dossier (REQ-EUF-005)

`EligibilityRule` SHALL carry the procurement thresholds for central and decentral
government per fund and year. When an `EuExpenditure` has `procurementRequired` set,
its `submit` transition SHALL also require a linked `aanbestedingsdossier` document.
The same holds, with `procurementRequired` unset, when its `grossAmount` is at or above
the threshold that an active `EligibilityRule` of the project's fund carries for the
project's `beneficiaryType`: `procurementThresholdCentral` for `centrale_overheid`,
`procurementThresholdDecentral` for `decentrale_overheid` and `onderwijsinstelling`
(the lowest, when several active rules carry one). For a `private_partij`, an unknown
beneficiary type or a fund without thresholds the flag alone decides.

#### Scenario: A procurement-bound IT purchase without its dossier

- GIVEN a declared expenditure of 285,000.00 with `procurementRequired` true and all evidence for its cost category, but no procurement dossier
- WHEN it is submitted
- THEN the submit is refused until an `aanbestedingsdossier` document is linked

@e2e exclude covered by tests/Unit/Lifecycle/EuExpenditureGuardTest.php::testSubmitBlockedWithoutProcurementDossier and ::testSubmitSucceedsWithProcurementDossier (phpunit)

#### Scenario: An amount above the threshold needs the dossier without the flag

- GIVEN an active ERDF eligibility rule with a decentral procurement threshold of 221,000.00
- AND a declared expenditure of 285,000.00 on a project of a `decentrale_overheid`, with all evidence for its cost category and `procurementRequired` unset
- WHEN it is submitted
- THEN the submit is refused until an `aanbestedingsdossier` document is linked

@e2e exclude covered by tests/Unit/Lifecycle/EuExpenditureGuardTest.php::testThresholdMakesExpenditureProcurementBound (phpunit)

### Requirement: Auditors read EU records through a read-only audit portal (REQ-EUF-006)

The Audit portal page (`/eu-fondsen/audit-portaal`, under the EU funds menu) SHALL list
`AuditTrail` entries with timestamp, project, expenditure, event type and actor role,
each opening its detail. The auditor role SHALL only read: no EU schema grants it
create, update or delete.

#### Scenario: An auditor browses the trail

- GIVEN audit-trail entries for bookings and declarations on an ERDF project
- WHEN an auditor opens EU funds > Audit portal
- THEN the entries are listed and open
- AND the auditor cannot change an expenditure, document or project

### Requirement: A financial correction links the corrected expenditure (REQ-EUF-008)

An `EuExpenditure` SHALL carry `correctionOfExpenditureId` linking the expenditure it
corrects (its `grossAmount` is not negative: the schema's minimum is 0), and an expenditure in audit SHALL move to `gecorrigeerd` through the `correct`
transition. Its lifecycle runs `posted`, `gedeclareerd` (declare), `submitted_at_ma`
(submit), `gecertificeerd` (certify), `paid_by_ec` (markPaid), `in_audit` (audit),
`gecorrigeerd` (correct), and records are kept 15 years.

#### Scenario: An audited expenditure is corrected
@e2e exclude covered by tests/Unit/Service/EuFondsenScenarioTest.php::testAnAuditedExpenditureIsCorrected (phpunit); the register declaration is what the scenario asserts, no screen of its own

- GIVEN an expenditure in `in_audit`
- WHEN a correction expenditure of 42,000.00 is recorded linking it through `correctionOfExpenditureId`
- AND the audited expenditure takes the `correct` transition
- THEN the audited expenditure is `gecorrigeerd` and the correction points at it

### Requirement: The EU audit trail is append-only (REQ-EUF-009)

The register SHALL declare an `AuditTrail` schema (project, expenditure, event type
`booking`, `declaration`, `certification`, `payment`, `correction` or `audit`, natural
person, organisation, actor role, timestamp, before and after state, justification,
evidence URI). Controllers, project leaders and the certifying authority MAY create
entries; no role MAY update or delete one.

#### Scenario: An entry cannot be changed
@e2e exclude covered in part by tests/Unit/Lifecycle/EuFondsenGuardsTest.php::testAuditTrailIsAppendOnlyInOpenRegister (phpunit: the AuditTrail schema declares appendOnly; the refusal of an update or delete itself is OpenRegister's ObjectService, not this app's code)

- GIVEN an audit-trail entry of event type `certification`
- WHEN a controller tries to update or delete it
- THEN the request is refused and the entry stays as it was

### Requirement: Visibility evidence is a supporting-document type (REQ-EUF-010)

`SupportingDocument.documentType` SHALL include `billboard_photo`, `website_screenshot`
and `media_evidence`, and a document SHALL carry `capturedAt`, `gpsCoordinates` and
`sourceUrl` and MAY be linked to a project (`euProjectId`) rather than an expenditure,
so a project's visibility evidence can be listed on the Supporting documents page.

#### Scenario: A billboard photo for a project
@e2e exclude covered by tests/Unit/Service/EuFondsenScenarioTest.php::testABillboardPhotoIsLinkedToAProject (phpunit); the register declaration is what the scenario asserts, no screen of its own

- GIVEN an ERDF project with an EU contribution of 650,000.00
- WHEN the project leader adds a `billboard_photo` with capture date and GPS coordinates linked to the project
- THEN it is listed among the project's supporting documents

### Requirement: An expenditure is declared only for an eligible cost category (REQ-EUF-011)

The register SHALL declare an `EligibilityRule` per fund (regulation article,
applicable cost categories, excluded activities, simplified cost option, flat rate,
VAT-not-eligible flag, procurement thresholds, required evidence) with the states
`active` and `superseded`. The `declare` transition of an `EuExpenditure` SHALL be
refused unless `eligibilityConfirmed` is true and an active rule for the project's fund
lists the expenditure's cost category. Any error in the check refuses the transition.

#### Scenario: A cost category no ESF+ rule lists
@e2e exclude covered by tests/Unit/Lifecycle/EuExpenditureGuardTest.php::testNonEligibleCostCategoryCannotDeclare and tests/Unit/Lifecycle/EuExpenditureGuardTest.php::testEligibleConfirmedExpenditureCanDeclare (phpunit; with an ESF+ rule listing personnel and external services, a capital expenditure cannot be declared; the positive case is tested on an ERDF rule listing external services, where a confirmed expenditure of that category can be declared)

- GIVEN an ESF+ project whose only active rule lists personnel and external services
- AND a confirmed travel expenditure on it
- WHEN it is declared
- THEN the declare is refused
- AND a confirmed external-services expenditure on the same project is declared
