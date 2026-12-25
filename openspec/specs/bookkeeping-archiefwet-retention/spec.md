---
status: done
---

# Specification: bookkeeping-archiefwet-retention

**Status**: proposed
**Scope**: shillinq
**Tier**: T3 (operations + NL compliance core)
**Depends on**: bookkeeping-general-ledger (T1)

## Purpose

Records retention enforcement per Archiefwet 1995 and Selectielijst Gemeenten 2020. Declares retention rules for every record type in Shillinq (T1, T2, T3), consumed by OR's lifecycle retention abstraction per ADR-022.

## Scope

- `RetentionRule` register (OR's abstraction, seeded by shillinq)
- Selectielijst Gemeenten 2020 seed data (~30 rule entries)
- Per-schema retention declarations via `x-openregister-lifecycle.retention`
- Operator-overrideable retention per administration
- Enforcement (purge/archive/anonymise) by OR engine

**Document retention policies, schedules and lifecycle (synced from archived bookkeeping-archiefwet-retention).**

REQ-RET-001 to REQ-RET-012 were ADDED by the archived change `2026-06-14-bookkeeping-archiefwet-retention`
but never reached this main spec. They are written as the code has them
(`lib/Settings/register.d/bookkeeping-archiefwet-retention.json`,
`lib/Guard/RetentionGuard.php`, `lib/Settings/seeds/retention-policies.json`). The retention
panel on a source document's own page (REQ-RET-013) is written as built. The list and detail
pages for `RetentionPolicy`, `RetentionSchedule` and `DocumentRetention`, with the search and
filtering of the archived REQ-RET-010, are REQ-RET-016; the compliance dashboard of the archived
REQ-RET-006 is REQ-RET-017.

## Requirements


### Requirement: REQ-ARC-001: OR retention abstraction

The system SHALL satisfy this requirement: OR retention abstraction.

This spec consumes OR's `x-openregister-lifecycle.retention` abstraction per ADR-022. Retention enforcement is entirely OR's responsibility; Shillinq only declares the retention rule references and seeds the rule definitions.

#### Scenario: Retention enforcement delegated to OR
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a Shillinq schema declares a retention rule reference via `x-openregister-lifecycle.retention`
- **WHEN** a record bound to that schema reaches its retention deadline
- **THEN** OR's lifecycle retention engine performs the enforcement, and Shillinq itself runs no retention logic beyond declaring the rule reference and seeding the rule definitions

### Requirement: REQ-ARC-002: RetentionRule register

The `RetentionRule` schema (defined in OR, seeded by Shillinq) SHALL include:
- `selectielijstCode` (e.g. "5.1.2", Selectielijst 2020 reference)
- `description` (e.g. "Financial records - 7 year retention")
- `retentionYears` (integer, 7 for financials; null for indefinite)
- `retentionTrigger` (optional, e.g. "10 years after grant settlement")
- `disposition` (enum: destroy, archive, anonymise, keep_indefinite)
- `legalBasis` (citation: "Archiefwet 1995 art. 5, Selectielijst 2020 §5.1.2")

#### Scenario: RetentionRule record carries required fields
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the `RetentionRule` schema is seeded by Shillinq into OR
- **WHEN** a retention rule record is created
- **THEN** it includes `selectielijstCode`, `description`, `retentionYears`, `retentionTrigger`, `disposition`, and `legalBasis`

### Requirement: REQ-ARC-003: Retention rule mapping

Every Shillinq schema (T1, T2, and all 9 other T3 schemas) MUST be mapped to a Selectielijst retention code in the spec's retention table. Mapping rules:

| Register | Selectielijst Code | Retention | Disposition |
|---|---|---|---|
| GLTransaction | 5.1.2 | 7 years | destroy |
| Invoice (T2) | 5.1.2 | 7 years | destroy |
| VatReturn | 5.1.2 | 7 years | archive |
| BcfClaim | 5.1.2 | 7 years | archive |
| Subsidie | 5.3.1 | 10 years after settlement | archive |
| Project | 5.2.1 | 7 years after closure | archive |
| Account | 5.1.1 | indefinite | keep |
| ... | ... | ... | ... |

#### Scenario: Every schema mapped to a Selectielijst code
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the full set of Shillinq schemas (T1, T2, and all 9 T3 schemas)
- **WHEN** the retention mapping table in this spec is reviewed
- **THEN** each schema has a Selectielijst retention code, retention period, and disposition (e.g. GLTransaction → 5.1.2 / 7 years / destroy, Subsidie → 5.3.1 / 10 years after settlement / archive)

### Requirement: REQ-ARC-004: Selectielijst seed

The system SHALL ship `selectielijst-gemeenten-2020.json` with 30+ retention rules from Selectielijst Gemeenten 2020, each with selectielijstCode, description, retentionYears, disposition, legalBasis.

#### Scenario: Selectielijst seed shipped and imported
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the app ships `selectielijst-gemeenten-2020.json`
- **WHEN** the seed is imported into the `RetentionRule` register
- **THEN** 30 or more retention rules from Selectielijst Gemeenten 2020 are present, each carrying selectielijstCode, description, retentionYears, disposition, and legalBasis

### Requirement: REQ-ARC-005: Per-schema retention declaration

Every Shillinq schema MUST declare `x-openregister-lifecycle.retention: { rule: "selectielijst:5.1.2" }` (or other applicable rule code).

#### Scenario: Schema declares retention rule reference
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** a Shillinq schema definition
- **WHEN** the schema is inspected
- **THEN** it declares `x-openregister-lifecycle.retention` with a `rule` referencing the applicable Selectielijst code (e.g. `selectielijst:5.1.2`)

### Requirement: REQ-ARC-006: Audit trail preservation

When OR's retention engine purges records, audit-trail-immutable hashes MUST be preserved per OR contract. Shillinq documents this expectation in the spec.

#### Scenario: Audit hashes survive a purge
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** records that have been purged by OR's retention engine
- **WHEN** the purge completes
- **THEN** the audit-trail-immutable hashes for those records remain preserved per the OR contract

### Requirement: REQ-ARC-007: Days-until-retention derived field

The system SHALL satisfy this requirement: Days-until-retention derived field.

Every retention-bound schema SHOULD carry a `daysUntilRetention` derived field computed as `(retentionUntil - today)`, visible to operators for planning.

#### Scenario: Operator sees days until retention

- **GIVEN** a retention-bound record with a `retentionUntil` date
- **WHEN** an operator views the record
- **THEN** a `daysUntilRetention` derived field is shown, computed as `(retentionUntil - today)`

### Requirement: REQ-ARC-008: Operator retention override

The system SHALL satisfy this requirement: Operator retention override.

Each `RetentionRule` record per administration MAY be overridden by the operator (e.g. local archiefverordening exceptions). Overrides carry audit citations of the local regulation.

#### Scenario: Operator overrides a retention rule per administration

- **GIVEN** an administration with a local archiefverordening exception
- **WHEN** the operator overrides the `RetentionRule` record for that administration
- **THEN** the override is applied for that administration and carries an audit citation of the local regulation

### Requirement: REQ-ARC-009: Manifest entry

The `src/manifest.json` SHALL declare:
- `Administratie > Bewaartermijnen` (type: detail, shows retention rules + daysUntilRetention for each record type)

Visibility: all administrations.

#### Scenario: Bewaartermijnen manifest entry present
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** `src/manifest.json` for the app
- **WHEN** the manifest is loaded for any administration
- **THEN** it declares an `Administratie > Bewaartermijnen` detail entry showing retention rules and `daysUntilRetention` per record type

### Requirement: REQ-ARC-010: Legal compliance

This spec SHALL cite:
- Archiefwet 1995, artikel 5 (retention obligation)
- Selectielijst Gemeenten 2020 (specific retention periods)
- AVG (GDPR) where anonymisation is required per art. 17

#### Scenario: Legal citations present in the spec
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** this retention specification
- **WHEN** its legal basis is reviewed
- **THEN** it cites Archiefwet 1995 artikel 5, Selectielijst Gemeenten 2020, and AVG (GDPR) art. 17 where anonymisation is required

### Requirement: The retention schemas the code uses are in the register (REQ-RET-014)

The `shillinq` register SHALL carry the schemas `RetentionPolicy`, `RetentionSchedule` and `DocumentRetention`, and SHALL declare them in its `schemas` list. Every default policy in `lib/Settings/seeds/retention-policies.json` SHALL be a valid `RetentionPolicy`, including the `slug` the seeder matches on, so seeding on install and on every repair run SHALL create each default once and SHALL NOT fail.

#### Scenario: A fresh install seeds the three default policies
@e2e exclude a repair step or migration run at install/upgrade, no screen
- **GIVEN** a fresh instance with OpenRegister and shillinq
- **WHEN** shillinq is enabled and its repair step runs
- **THEN** `RetentionPolicy` SHALL hold `default-financial-5yr`, `tax-documents-7yr` and `general-admin-3yr`, and "retention policy seeding failed" SHALL NOT be logged

#### Scenario: A second repair run seeds nothing
@e2e exclude a repair step or migration run at install/upgrade, no screen
- **GIVEN** the three default policies seeded
- **WHEN** the repair step runs again
- **THEN** no policy SHALL be created and all three SHALL be reported as skipped

### Requirement: REQ-RET-001 — Configure retention policies per document type

A `RetentionPolicy` SHALL require `name`, `documentType` and `retentionYears` (whole years), where
`documentType` is one of `financial-record`, `tax-record`, `general-record`, `contract`, `invoice`,
`receipt` or `ledger-entry`. It MAY carry a `slug`, `legalHoldAllowed`, `exemptionCategories` and
an operator `description` of its legal basis.

#### Scenario: A policy without a document type is refused
@e2e exclude covered by tests/Unit/Scenario/RetentionLifecycleScenariosTest.php::testAPolicyWithoutADocumentTypeIsRefused (phpunit)

- **GIVEN** a records officer
- **WHEN** they save a `RetentionPolicy` with a name and 7 retention years but no `documentType`
- **THEN** the save SHALL be refused as invalid.

### Requirement: REQ-RET-002 — Link documents to retention schedules

A `RetentionSchedule` SHALL link one document (`documentId`, polymorphic) to its governing policy
(`policyId`) with `startDate` and `retentionYears` copied from the policy when the schedule is
made, so a later policy change does not move an existing schedule. `retentionEndDate` SHALL be the
materialised calculation `startDate` plus `retentionYears` years, and `reviewDueDate` the
materialised calculation 30 days before that end date.

#### Scenario: The schedule dates follow from the start date
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testTheScheduleDatesFollowFromTheStartDate (phpunit)

- **GIVEN** a `RetentionSchedule` with `startDate` 2026-03-15 and `retentionYears` 7
- **WHEN** it is saved
- **THEN** `retentionEndDate` SHALL be 2033-03-15 and `reviewDueDate` 2033-02-13.

### Requirement: REQ-RET-003 — Track document lifecycle through retention states

A `DocumentRetention` SHALL require `documentId`, `policyId` and `status`, and SHALL declare an
`x-openregister-lifecycle` on `status` starting in `active` with the transitions `initiateReview`
(active to under-review), `confirmRetention` (under-review to retained), `scheduleDisposal`
(retained to scheduled-for-deletion) and `executeDisposal` (scheduled-for-deletion to deleted).

#### Scenario: A new retention record starts active
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testANewRetentionRecordStartsActive (phpunit)

- **GIVEN** a document under the 5-year financial policy
- **WHEN** its `DocumentRetention` is created
- **THEN** its `status` SHALL be `active` and the only transition offered SHALL be `initiateReview`.

### Requirement: REQ-RET-004 — Enforce review deadlines per Archiefwet timelines

`initiateReview` SHALL be guarded by `RetentionGuard::requiresReview`: it is allowed only when the
record's `reviewDueDate` is today or earlier and no legal hold is set. A record without a
`reviewDueDate` SHALL fail closed.

#### Scenario: A review cannot start before its due date
@e2e exclude covered by tests/Unit/Scenario/RetentionLifecycleScenariosTest.php::testTheReviewTransitionIsGuardedByTheDueDateCheck and tests/Unit/Guard/RetentionGuardTest.php::testRequiresReviewDeniesWhenNotYetDue (phpunit)

- **GIVEN** an active `DocumentRetention` with `reviewDueDate` next month
- **WHEN** a records officer runs `initiateReview`
- **THEN** the transition SHALL be refused.

### Requirement: REQ-RET-005 — Handle legal holds and exceptions

A `DocumentRetention` with `legalHold: true` SHALL NOT start a review, be scheduled for disposal or
be disposed, whatever its dates. Exceptions (legal holds, court orders, regulatory exemptions) are
appended to its `exceptions` array; a policy states with `legalHoldAllowed` whether its documents
may be held.

#### Scenario: A held document past its end date is not disposed
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testAHeldDocumentPastItsEndDateIsNotDisposed (phpunit)

- **GIVEN** a retained `DocumentRetention` whose `retentionEndDate` has passed and `legalHold: true`
- **WHEN** `scheduleDisposal` is run
- **THEN** the transition SHALL be refused.

### Requirement: REQ-RET-006 — Generate compliance reports

`RetentionPolicy` SHALL declare the aggregation `countByDocumentType`, and `DocumentRetention` the
aggregations `activeLegalHoldCount`, `pendingDisposalCount` (status scheduled-for-deletion) and
`countByStatus`, as the counting basis of retention reporting.

#### Scenario: Pending disposals are counted
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testPendingDisposalsAreCounted (phpunit)

- **GIVEN** three `DocumentRetention` records in `scheduled-for-deletion` and two `active`
- **WHEN** the `pendingDisposalCount` aggregation is read
- **THEN** it SHALL return 3.

### Requirement: REQ-RET-007 — Audit all retention actions

`RetentionPolicy`, `RetentionSchedule` and `DocumentRetention` SHALL enable OpenRegister's audit
trail, so every create, update, lifecycle transition and delete is recorded with actor and time.
There is no app-local retention log.

#### Scenario: A disposal is in the audit trail
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testADisposalIsInTheAuditTrail (phpunit)

- **GIVEN** a `DocumentRetention` moved to `deleted` by `executeDisposal`
- **WHEN** its audit trail is read
- **THEN** it SHALL show the transition with the acting user and the time.

### Requirement: REQ-RET-008 — Prevent deletion of documents before review completion

Disposal SHALL only follow a completed review: `scheduleDisposal` starts from `retained`, which is
reached only through `confirmRetention` from `under-review`. `scheduleDisposal` and
`executeDisposal` SHALL be guarded by `RetentionGuard::allowsDisposal`, allowed only when
`retentionEndDate` is today or earlier and no legal hold is set; a record without a
`retentionEndDate` SHALL fail closed.

#### Scenario: An active document cannot be scheduled for disposal
@e2e exclude covered by tests/Unit/Scenario/RetentionLifecycleScenariosTest.php::testAnActiveDocumentCannotBeScheduledForDisposal (phpunit)

- **GIVEN** an active `DocumentRetention` whose `retentionEndDate` has passed
- **WHEN** a disposal is attempted
- **THEN** `scheduleDisposal` SHALL NOT be offered, because the document was never reviewed.

### Requirement: REQ-RET-009 — Support organization-wide and administration-specific policies

A `RetentionPolicy` without `administrationId` SHALL apply organisation-wide; one with an
`administrationId` is that administration's override. A `DocumentRetention` carries the
`administrationId` that owns the document.

#### Scenario: An administration keeps its own longer policy
@e2e exclude covered by tests/Unit/Scenario/ArchiefwetRetentionScenariosTest.php::testAnAdministrationKeepsItsOwnLongerPolicy (phpunit)

- **GIVEN** the organisation-wide `default-financial-5yr` policy
- **WHEN** a records officer saves a financial-record policy of 10 years with `administrationId` A
- **THEN** both policies SHALL exist, the second scoped to administration A.

### Requirement: REQ-RET-011 — Interface with OpenRegister's archival-destruction lifecycle

The `DocumentRetention` lifecycle SHALL declare that it consumes `openregister:archival-destruction`
with the retention envelope `archiefwet:1995`, default period `P5Y`; the effective period is the
governing policy's `retentionYears`. Shillinq ships no retention sweep or destruction job of its own.

#### Scenario: The lifecycle names the OpenRegister workflow
@e2e exclude covered by tests/Unit/Scenario/RetentionLifecycleScenariosTest.php::testTheLifecycleNamesTheOpenregisterArchivalDestructionWorkflow (phpunit)

- **GIVEN** the shipped register
- **WHEN** the `DocumentRetention` lifecycle is read
- **THEN** it SHALL name `openregister:archival-destruction` as the workflow it consumes.

### Requirement: REQ-RET-012 — Provide seed data for common retention policies

The app SHALL ship `lib/Settings/seeds/retention-policies.json` with three default policies:
`default-financial-5yr` (financial-record, 5 years, legal hold allowed), `tax-documents-7yr`
(tax-record, 7 years, legal hold allowed) and `general-admin-3yr` (general-record, 3 years, no
legal hold). Seeding is covered by REQ-RET-014.

#### Scenario: The seed holds three defaults

- **GIVEN** the shipped seed
- **WHEN** it is read
- **THEN** it SHALL list the three policies with 5, 7 and 3 retention years.

@e2e exclude covered by tests/Unit/Scenario/SeedFileScenariosTest.php::testRetentionSeedListsThreePoliciesOfFiveSevenAndThreeYears (phpunit)

### Requirement: A list shows the records whose retention period has ended (REQ-RET-015)

The system SHALL list every retention-bound record whose retention end date
lies before today. The end date is the record's reference date plus the
retention period of its `RetentionRule`. The list SHALL show the register,
the record, the rule, the end date and the disposition. A record under a
legal hold SHALL NOT appear on the list.

#### Scenario: A posted transaction from 2018 is due for destruction

- **GIVEN** a `GLTransaction` posted on 15 March 2018 under rule 5.1.2 (7 years, destroy)
- **WHEN** a bookkeeper opens the list of records due for destruction on 12 November 2026
- **THEN** the transaction is listed with end date 15 March 2025 and disposition destroy

#### Scenario: A recent transaction stays off the list

- **GIVEN** a `GLTransaction` posted on 1 February 2022 under rule 5.1.2
- **WHEN** the bookkeeper opens the list on 12 November 2026
- **THEN** the transaction is not listed

#### Scenario: A record under a legal hold stays off the list

- **GIVEN** an `ARInvoice` whose retention ended in 2024 and which carries a legal hold
- **WHEN** the bookkeeper opens the list
- **THEN** the invoice is not listed

### Requirement: Retention policies, schedules and document retention have pages (REQ-RET-016)

Under Reporting & Compliance the app SHALL offer a list and a detail page for each of
`RetentionPolicy`, `RetentionSchedule` and `DocumentRetention`. The `DocumentRetention` list SHALL
filter on status, retention policy, legal hold and review-due date (the archived REQ-RET-010), and
a retention policy's page SHALL list the document retentions whose `policyId` is that policy.

#### Scenario: A compliance officer lists the documents under a legal hold

- **GIVEN** two `DocumentRetention` records, one with `legalHold` true and one with `legalHold` false
- **WHEN** a compliance officer opens Reporting & Compliance > Document retention and filters on legal hold
- **THEN** only the record with the legal hold is listed, with its document, policy, status and review-due date

#### Scenario: A policy's page shows the document retentions under it

- **GIVEN** a `RetentionPolicy` "Financial records, 7 years" and a `DocumentRetention` whose `policyId` is that policy
- **WHEN** the officer opens the policy from Reporting & Compliance > Retention policies
- **THEN** the page shows the policy's document type and retention period, and lists that document retention

#### Scenario: A retention schedule shows its dates

- **GIVEN** a `RetentionSchedule` with start date 15 January 2024, 5 years, end date 15 January 2029 and review due 16 December 2028
- **WHEN** the officer opens it from Reporting & Compliance > Retention schedules
- **THEN** the page shows the document, the policy, the start date, the period, the end date and the review-due date

### Requirement: A retention dashboard counts what needs attention (REQ-RET-017)

Under Reporting & Compliance a Retention dashboard SHALL count, from `DocumentRetention`, the
reviews that are overdue (status active or under-review, review-due date before today), the
active legal holds, and the documents whose retention ends within 30 and within 90 days. It SHALL
list the overdue documents and the disposed documents (status deleted).

#### Scenario: An overdue review is counted and listed

- **GIVEN** a `DocumentRetention` with status active and review-due date yesterday, and one with review-due date next month
- **WHEN** a compliance officer opens Reporting & Compliance > Retention dashboard
- **THEN** Overdue reviews shows 1 and the overdue list holds only the first document

#### Scenario: Retention ending soon is counted per window

- **GIVEN** a `DocumentRetention` with status retained whose retention ends in 20 days, and one whose retention ends in 60 days
- **WHEN** the officer opens the Retention dashboard
- **THEN** Pending disposal (30 days) shows 1 and Pending disposal (90 days) shows 2

### Requirement: A source document's page shows its retention (REQ-RET-013)

The detail pages of an outgoing invoice (`ARInvoice`), a supplier invoice (`SupplierInvoice`), a
receipt (`Receipt`) and a journal entry (`JournalEntry`) SHALL show a Retention section listing the
`DocumentRetention` records whose `documentId` is that document, each with its status, its
review-due date and its retention end date, and on the supplier invoice, receipt and journal
entry pages also its retention policy and legal hold. A row SHALL open the document retention's
own page (REQ-RET-016), where the policy, the schedule and the exceptions are shown. A document
without a `DocumentRetention` SHALL show an empty section, not an error. The section only reads:
retention is recorded on the Document retention pages, not on the source document.

#### Scenario: An invoice shows when its retention ends
- **GIVEN** an `ARInvoice` and a `DocumentRetention` with that invoice's id as `documentId`, status active, review due 16 December 2028 and retention ending 15 January 2029
- **WHEN** a user opens the invoice from Accounts receivable
- **THEN** the Retention card shows "Retention ends 15 January 2029", "Review due 16 December 2028" and an Active status pill, and clicking the row opens that document retention

#### Scenario: A receipt under a legal hold shows it
- **GIVEN** a `Receipt` and a `DocumentRetention` for it with `legalHold` true
- **WHEN** a user opens the receipt
- **THEN** its Retention section lists the record with its policy, status, review-due date, retention end date and Legal hold set

#### Scenario: A document without retention shows an empty card
- **GIVEN** an `ARInvoice` with no `DocumentRetention` pointing at it
- **WHEN** a user opens the invoice
- **THEN** the Retention card says "No retention is recorded for this invoice."

## Non-Goals

- No app-local retention sweep job (OR's job)
- No anonymisation algorithm (OR's responsibility per GDPR compliance)

## Reuse

- Retention enforcement via OR `x-openregister-lifecycle.retention` (ADR-022)
- Seed import via repair step (ADR-022)
- Audit trail preservation via OR audit-trail-immutable (ADR-022)

## Dependencies

- All other specs (references all T1, T2, T3 schemas)
- OR: lifecycle.retention engine, audit-trail-immutable
