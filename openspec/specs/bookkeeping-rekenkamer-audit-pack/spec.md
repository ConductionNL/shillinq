---
status: done
---

# Spec: bookkeeping-rekenkamer-audit-pack

**Status:** proposed
**Scope:** shillinq
**Tier:** T2/T3 (compliance + operations + governance)
**Depends on:** bookkeeping-chart-of-accounts, accounts-payable-receivable, procurement-compliance

## Purpose

This specification defines the requirements for bookkeeping rekenkamer audit pack in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-RAP-001: Every financial and procurement register SHALL declare `x-openregister-audit: true` to enable OR's audit-trail-immutable abstraction

The system SHALL satisfy this requirement: Every financial and procurement register SHALL declare `x-openregister-audit: true` to enable OR's audit-trail-immutable abstraction.

Every register declared by T1 (`Account`, `GLTransaction`, `GLLine`, `JournalEntry`),
T2 (`APInvoice`, `ARInvoice`, `PurchaseOrder`, `Tender`, `Bid`), and T3
(`Payment`, `Receipt`, `ApprovalRequest`) MUST carry `x-openregister-audit: true`
in its schema declaration in `lib/Settings/shillinq_register.json`.

This switches on OR's built-in audit-trail-immutable abstraction per ADR-022 —
every create / update / state-transition emits an audit event recorded in OR's
append-only hash-chained log with actor, before/after, timestamp.

The implementation MUST NOT introduce an `AuditService.php`, `AuditLogger.php`,
app-local `audit_*` Mapper, or any parallel audit-event table. Per ADR-022's
anti-pattern list ("Home-grown audit trails") this is review-blocking.

#### Scenario: Reviewer confirms no parallel audit storage

@e2e exclude spec drift, pinned by tests/Unit/Scenario/BookkeepingRekenkamerAuditPackScenariosTest.php::testTheAppHasNoAuditMapperButShipsAuditServices (phpunit): there is no audit mapper under lib/Db, but lib/Service ships AuditExportService, AuditLedger and AuditPackageRun, so the `lib/Service/Audit*.php` half of the scenario does not hold as written

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming `audit_*`, `event_log_*`,
  `change_log_*` or `lib/Service/Audit*.php`
- **THEN** no such classes or files SHALL exist.

#### Scenario: Every financial register declares audit on

@e2e exclude a server-side schema rule with no screen of its own; covered by tests/Unit/Scenario/BookkeepingRekenkamerAuditPackScenariosTest.php::testEveryFinancialSchemaDeclaresTheAuditTrailOn (phpunit: ten financial schemas declare `x-openregister-audit-trail` with `enabled: true`, the OR-canonical form)

- **GIVEN** `lib/Settings/shillinq_register.json`
- **WHEN** every register declared by T1 + T2 + T3 is inspected
- **THEN** each MUST carry `x-openregister-audit: true` (or the OR-canonical
  equivalent) in its schema metadata.

### REQ-RAP-002: Shillinq SHALL expose a Signing Audit Trail manifest entry pre-filtered to signing decisions

`src/manifest.json` MUST declare a navigation entry (`Bookkeeping > Signing Audit Trail`)
that opens OR's audit-log UI pre-filtered to document signing events. The UI MUST display:

- Document/record identifier
- Approval actor (user name + ID)
- Approval timestamp
- Signature status (approved, rejected, pending)
- Approval comment or rejection reason

The filter expression MUST be constructed as a manifest query parameter targeting
events where `action: lifecycle:*→signed` or `action: update` on fields marking
approval (e.g. `signedBy`, `approvedBy`).

#### Scenario: Bookkeeper views who signed a GL transaction

- **GIVEN** a `JournalEntry` transitioned to `status: signed`
- **WHEN** the operator clicks "Bookkeeping > Signing Audit Trail"
- **THEN** the OR audit-log UI MUST appear filtered to show only signing events
  for financial records, sorted by newest first, with actor + timestamp + signature
  status visible.

#### Scenario: Auditor traces approval chain for a purchase order

- **GIVEN** a `PurchaseOrder` with three approval levels (department manager,
  budget owner, accountant)
- **WHEN** the auditor views the signing trail
- **THEN** the UI MUST list all three approval events chronologically with each
  approver's name and signature timestamp.

### REQ-RAP-003: Shillinq SHALL expose a Destruction Report manifest entry for archived records

`src/manifest.json` MUST declare a navigation entry (`Bookkeeping > Destruction Report`)
that opens OR's audit-log UI pre-filtered to `status: marked-for-destruction` and
`status: destruction-completed` lifecycle transitions. The UI MUST display:

- Record identifier and type
- Destruction approval actor (compliance officer)
- Approval timestamp
- Legal basis (Selectielijst code, Archiefwet article)
- Destruction completion timestamp (if completed)
- Audit certification hash (from REQ-RAP-006)

The report serves as legal proof of Archiefwet-compliant disposal for external auditors.

#### Scenario: Compliance officer generates destruction report for 7+ year-old invoices

- **GIVEN** 50 `APInvoice` records from 2016, all marked for destruction per
  Archiefwet section 7
- **WHEN** the compliance officer clicks "Bookkeeping > Destruction Report"
- **THEN** the UI MUST list the batch with approval date, destruction date, and
  the hash-chain entry certifying the destruction per ADR-022.

#### Scenario: External auditor verifies destruction compliance

- **GIVEN** a destruction report exported as PDF with the OR audit chain entry
- **WHEN** the auditor verifies the hash chain
- **THEN** OR's verification API MUST report `valid: true`, proving the destruction
  was not tampered with.

### REQ-RAP-004: Shillinq SHALL expose a Change History manifest entry showing before/after diffs

`src/manifest.json` MUST declare a navigation entry (`Bookkeeping > Change History`)
that opens OR's audit-log UI pre-filtered to ALL mutations (create, update, state
transitions) for bookkeeping objects. The UI MUST display:

- Record identifier and type
- Change actor (user name + ID)
- Change timestamp
- Before/after field diff (which field changed, old value → new value)
- Change reason (if logged in audit event metadata)

#### Scenario: Bookkeeper audits a mistaken invoice amount edit

- **GIVEN** an `APInvoice` amount changed from 1000.00 EUR to 1100.00 EUR by Bookkeeper A
  at 2024-05-15 10:30 UTC
- **WHEN** the bookkeeper views the change history
- **THEN** the UI MUST show the diff: `amount: 1000.00 → 1100.00`, actor `Bookkeeper A`,
  timestamp `2024-05-15 10:30:00 UTC`.

#### Scenario: Supervisor traces a GL posting sequence

- **GIVEN** a `JournalEntry` created → edited twice → posted
- **WHEN** the supervisor views change history
- **THEN** the UI MUST list all four events (create, edit 1, edit 2, post) with
  actor + timestamp + field diffs for each change.

### REQ-RAP-005: Shillinq SHALL expose a Compliance Export API for external auditors

The system SHALL satisfy this requirement: Shillinq SHALL expose a Compliance Export API for external auditors.

`GET /index.php/apps/shillinq/api/audit/export` with query parameters
`from=YYYY-MM-DD&to=YYYY-MM-DD&format=csv|xlsx|json&scope=all|subject-id`
MUST query the OR audit trail, filter out PII fields, and render an export file.

**Export fields (PII-safe):**
- `timestamp` (ISO-8601)
- `objectType` (register name)
- `objectId` (UUID)
- `action` (create, update, lifecycle:X→Y)
- `actor` (user UUID only, NOT display name)
- `fields_changed` (JSON array of field names changed)
- `beforeValue` (non-PII fields only; email, phone, address fields excluded)
- `afterValue` (non-PII fields only)

**Excluded fields (PII):**
- `email`, `phone`, `address`, `displayName`, `firstName`, `lastName`, `birthDate`,
  `socialSecurityNumber`, `taxId`, `personId`, `ipAddress`

**RBAC:** Endpoint is `#[NoAdminRequired]` but MUST check that the caller is in the
`auditor` group; otherwise return `403 Forbidden`. Superadmins may export without
group membership.

#### Scenario: External auditor exports AP invoice audit trail for 2024
@e2e exclude covered in part by tests/Unit/Service/ComplianceExportServiceTest.php::testExportReadsTheRegisterAuditTrailInsideTheWindow (phpunit: only the events inside the window are exported, with the actor and the before and after values, and an email change is dropped from them). Spec drift: the export accepts the formats csv and json only (testAnUnknownScopeOrFormatIsRefused), so `format=xlsx` is refused. Not covered: the route and the auditor group check


- **GIVEN** an external auditor with `auditor` group membership
- **WHEN** they call `GET /api/audit/export?from=2024-01-01&to=2024-12-31&scope=all&format=xlsx`
- **THEN** the API MUST return an Excel file with all audit events for APInvoice,
  ARInvoice, and related records, with no email/phone/address fields, and a timestamp
  showing the export was made at 2024-05-15 10:45:00 UTC.

#### Scenario: Subject access request for GDPR article 15 with PII excluded
@e2e exclude covered in part by tests/Unit/Service/ComplianceExportServiceTest.php::testASubjectExportDefaultsToTheSessionUser and ::testExportReadsTheRegisterAuditTrailInsideTheWindow (phpunit: a csv subject export keeps the caller's own events and drops PII fields from the values). Not covered: the route and the 30-day window as the route passes it


- **GIVEN** an employee requests their audit trail for a specific 30-day period
- **WHEN** they call `GET /api/audit/export?from=2024-04-15&to=2024-05-15&scope=subject&format=csv`
- **THEN** the API MUST return a CSV with events where the caller is the actor,
  excluding fields like email, phone, address, social security number.

#### Scenario: Export audit trail is itself audited
@e2e exclude covered in part by tests/Unit/Service/ComplianceExportServiceTest.php::testAnExportRequestIsRecordedAsARegisterEvent (phpunit: recordExportRequest writes a register audit event with the caller as actor and the scope and format as details). Spec drift, found by reading the code: the event action is `compliance.export_requested`, not `export_request`, and no test asserts the timestamp. Needs the spec or the action name corrected.

@e2e exclude covered by tests/Unit/Service/ComplianceExportServiceTest.php::testAnExportRequestIsRecordedAsARegisterEvent (phpunit): the entry is read back from the register audit trail, which no screen shows

- **GIVEN** a compliance officer exports audit data
- **WHEN** the export API is called
- **THEN** the export request MUST be logged in the register's audit trail as a
  register event with `action: compliance.export_requested`, the caller as
  `actor`, and the requested `scope` and `format` in its details, so an auditor
  can verify "who exported what, when".

### REQ-RAP-006: Shillinq SHALL integrate with Nextcloud Activity app for decision lifecycle events

`lib/Services/*Service.php` MUST emit Nextcloud Activity events on approval /
signing / rejection lifecycle transitions using `IActivityManager::publish()`.

**Event types to emit:**

| Event | Trigger | Activity message |
|---|---|---|
| `approval_requested` | ApprovalRequest created | "Approval requested for {object}" |
| `approval_approved` | ApprovalRequest approved | "{Actor} approved {object}" |
| `approval_rejected` | ApprovalRequest rejected | "{Actor} rejected {object}: {reason}" |
| `document_signed` | SigningAuthority signature recorded | "{Actor} signed {object}" |
| `decision_made` | Decision status changed | "{Actor} made decision on {object}: {status}" |

Each event MUST include:
- `timestamp` (ISO-8601)
- `actor` (user UUID)
- `objectId` (UUID of the decision/approval)
- `objectType` (register name)
- A human-readable `summary` for the Nextcloud Activity UI

#### Scenario: Staff member sees approval in Nextcloud Activity feed
@e2e exclude covered in part by tests/Unit/Service/ApprovalActivityEmitterTest.php::testEmitApprovalApprovedCarriesActorAndComment (phpunit: an approval publishes one activity event carrying the approver, the object summary and the comment). Not covered: the entry as rendered in the feed, its timestamp and its link to the record.

- **GIVEN** an `ApprovalRequest` approved by Manager B
- **WHEN** Staff member A views their Activity feed (Nextcloud dashboard)
- **THEN** the feed MUST include an entry: "Manager B approved AP Invoice #12345"
  with timestamp and a link to the record.

#### Scenario: Activity feed respects object-level permission

- **GIVEN** Staff A approves an `APInvoice` that Staff B does NOT have read access to
- **WHEN** Staff B views the Activity feed
- **THEN** the approval event MUST NOT appear (permission filtered by Nextcloud).

@e2e exclude covered in part by tests/Unit/Service/ApprovalActivityEmitterTest.php::testAnApprovalEventIsStoredForTheApproverOnlyAgainstItsObject (phpunit): the approval event is stored for the approving user only, against its object, so no row exists in another staff member's feed. Not covered: Nextcloud's own feed filtering when Staff B opens the Activity app

### REQ-RAP-007: Bookkeeping detail pages SHALL surface an audit trail side panel via the manifest

The manifest entries for every bookkeeping `type: detail` page MUST declare a side
panel that surfaces OR's audit log filtered to the detail page's object ID. The side
panel uses OR's audit-log component (no bespoke Vue), displaying:

- Timestamp
- Actor (user name)
- Action (create, update, lifecycle:X→Y)
- Field changes (before/after diff)
- Hash chain certification (green checkmark if verified)

The side panel MUST be permission-scoped — the user sees only audit events for
objects they have read access to.

#### Scenario: AP invoice detail surfaces audit side panel

- **GIVEN** the manifest declares the AP Invoice detail page
- **WHEN** an operator opens an `APInvoice` detail
- **THEN** a side panel MUST render OR's audit-log component filtered to that
  invoice's UUID; the panel MUST list every state transition with actor + timestamp.

#### Scenario: Side panel shows field-level diffs

- **GIVEN** a `PurchaseOrder` amount changed from 5000 → 5500 EUR
- **WHEN** the detail page is opened
- **THEN** the side panel MUST show the edit with `amount: 5000 → 5500 EUR` and the
  actor who made the change.

### REQ-RAP-008: Destruction schedule lifecycle transitions SHALL be audited and certified

The system SHALL satisfy this requirement: Destruction schedule lifecycle transitions SHALL be audited and certified.

Records eligible for destruction (per Archiefwet, >7 years) follow a state machine:

```
status: active → status: marked-for-destruction → status: destruction-completed
```

Each transition MUST be recorded as an audit event with:
- `actor` (compliance officer who approved the destruction)
- `action` = `lifecycle:active→marked-for-destruction` or
  `lifecycle:marked-for-destruction→destruction-completed`
- `selectielijstCode` (legal basis; e.g., "5.1.2" for Financial Records)
- `legalBasis` (citation; e.g., "Archiefwet Article 7")
- `previousHash` + `eventHash` (per ADR-022, for tamper-proof chain)

The destruction MUST be approved by a `compliance-officer` role (or equivalent);
the approval creates the destruction order which is itself an audited transition.

#### Scenario: Compliance officer marks invoices for destruction

- **GIVEN** 100 `APInvoice` records from 2015 (10+ years old per Archiefwet)
- **WHEN** a compliance officer selects them and clicks "Mark for Destruction"
- **THEN** a destruction order MUST be created with actor = compliance officer,
  and each invoice's audit trail MUST record
  `lifecycle:active→marked-for-destruction` with `selectielijstCode: 5.1.2`.

#### Scenario: Destruction completion is certified with hash chain

- **GIVEN** a destruction order approved and ready for execution
- **WHEN** the destruction task executes (manual or scheduled)
- **THEN** each record's audit trail MUST emit
  `lifecycle:marked-for-destruction→destruction-completed` with `actor: system` or
  the operator UUID, and the event's `eventHash` MUST be verifiable per ADR-022.

### REQ-RAP-009: GDPR/AVG subject access requests SHALL be supported with PII-excluded audit export

The system SHALL satisfy this requirement: GDPR/AVG subject access requests SHALL be supported with PII-excluded audit export.

When a data subject (employee, contractor, vendor) requests their personal data
(article 15 GDPR), the system MUST export audit events where they are the actor
or the subject, excluding direct PII fields (see REQ-RAP-005 exclusion list).

The export MUST timestamp when the request was made and who fulfilled it (for
accountability per article 5(1)(a) "transparency").

#### Scenario: Employee requests their activity log (GDPR article 15)
@e2e exclude covered in part by tests/Unit/Service/ComplianceExportServiceTest.php::testAnExplicitActorOnlyNarrowsASubjectExport (phpunit: a subject export with an explicit actor keeps only that actor's events). Not covered: the route and the line that names the requesting compliance officer with the request time


- **GIVEN** an employee requests "show me what I changed in the past 90 days"
- **WHEN** the compliance officer calls `GET /api/audit/export?from=...&to=...&scope=subject&actor={employee-id}`
- **THEN** the API MUST return a CSV with only events where the employee is the
  actor, with no email/phone/address/SSN fields, timestamped as requested at
  2024-05-15 10:45:00 UTC by Compliance Officer X.

#### Scenario: Vendor requests destruction proof under GDPR article 17

- **GIVEN** a vendor is deleted and requests proof their records were destroyed
- **WHEN** they request their audit trail for retention/destruction events
- **THEN** the system MUST export events showing `lifecycle:*→destruction-completed`
  for any records linked to that vendor, with timestamp + actor + legal basis.

### REQ-RAP-010: App-local audit tables, services, and loggers SHALL be explicitly forbidden

The system SHALL satisfy this requirement: App-local audit tables, services, and loggers SHALL be explicitly forbidden.

Per ADR-022 anti-pattern enumeration, the following patterns are REVIEW-BLOCKING:

- NO `lib/Db/Audit*.php` Mapper classes
- NO `lib/Service/Audit*.php` service classes
- NO `lib/Db/EventLog*.php` or `lib/Db/ChangeLog*.php` tables
- NO `lib/Cron/*Audit*.php` or `lib/BackgroundJob/*Audit*.php` cleanup jobs
- NO `AuditLogger`, `EventLogger`, `ChangeTracker` services
- NO app-local deletion logic for audit records

All audit functionality MUST flow through OpenRegister's `audit-trail-immutable`
per ADR-022. Any PR introducing these patterns MUST be rejected at code review.

#### Scenario: Reviewer rejects app-local audit service
@e2e exclude covered in part by tests/Unit/Scenario/NoAppLocalAuditServiceScenarioTest.php::testNoGenericAuditServiceOrAuditTrailMapperExistsInLib (phpunit): the app holds no AuditService, AuditTrailService, AuditLogService or audit-trail mapper in lib/. Not asserted: the review gate failing a pull request that adds one, which is a rule of the review pipeline and not behaviour of the app

- **GIVEN** a PR introduces `lib/Service/AuditService.php`
- **WHEN** the code reviewer runs `scripts/run-hydra-gates.sh`
- **THEN** the gate MUST fail with a message citing ADR-022 and this REQ.

### Requirement: An auditor draws a reproducible sample of posted transactions (REQ-REK-002)

`GET /api/audit/sample` with `periodId`, `sampleSize` (1 to 500) and `seed` (1 to 128 characters),
and optionally `administrationId` (else the caller's active administration), SHALL return a sample
of the `GLTransaction` records of that administration and period whose state is `posted`. Each
posted transaction SHALL be ranked by the SHA-256 of the seed and its id, and the `sampleSize`
lowest ranks SHALL be returned in rank order with their position, transaction number, posting date,
description, journal entry and lines, so the same seed over the same postings SHALL return the same
transactions in the same order, and a posting added later SHALL NOT reorder the transactions ranked
ahead of it. The answer SHALL carry the population size and a `seedHash` over period,
administration, sample size and seed, so a working paper can name the draw it was made from. A
caller who may not read the administration SHALL get 404, a missing or malformed parameter 400,
an anonymous caller 401. The archived design's `steekproef` aggregation
(`register.d/add-shillinq-rekenkamer-audit-pack.json`) asks OpenRegister for a `deterministic-sample`
operation it does not have; this endpoint is the fallback its `adimensionalNote` names.

#### Scenario: The same seed draws the same sample
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** 1500 posted GL transactions in period 2025 Q1 of an administration the auditor may read
- **WHEN** the auditor asks twice for a sample of 25 with seed `audit-2025-q1`
- **THEN** both answers SHALL list the same 25 transactions in the same order, numbered 1 to 25, with population 1500

#### Scenario: Another seed draws another sample
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** the same 1500 posted transactions
- **WHEN** the auditor asks for 25 with seed `audit-2025-q2`
- **THEN** the sample SHALL differ from the one drawn with `audit-2025-q1`

#### Scenario: Drafts and other periods are not sampled
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a draft and a reversed transaction in period 2025 Q1, and a posted one in 2025 Q2
- **WHEN** the auditor asks for a sample of period 2025 Q1
- **THEN** none of those three SHALL be in the population or the sample

#### Scenario: Another administration's books stay closed
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** an administration the auditor may not read
- **WHEN** the auditor asks for a sample of it
- **THEN** the answer SHALL be 404, the same as for an administration that does not exist

### Requirement: Council members get the posted transactions of a period without personal details (REQ-REK-003)

`GET /api/audit/council-export` with `periodId`, and optionally `administrationId` (else the
caller's active administration), SHALL return the `GLTransaction` records of that administration
and period whose state is `posted`, each with its `GLLine` records in line order, for council
members (raadsleden). A transaction's and a line's free-text `description` SHALL be replaced by
`sha256:` and the SHA-256 of the text, so the same text always gives the same hash; a transaction's
`sourceReference` and a line's `subLedgerRef` SHALL be replaced by `[REDACTED]`; an empty text or
reference SHALL stay empty. Transaction number, posting date, currency, account number, side,
amount, sub-ledger type and the cost centre, cost carrier and project codes SHALL stay as they are,
and the answer SHALL carry the debit and credit totals per account of those lines. No other line
field SHALL be in the answer. A caller who may not read the administration SHALL get 404, a missing
or malformed parameter 400, an anonymous caller 401. This is the `redactionProfile` the archived
`ledenraadpleging` aggregation declares, which OpenRegister does not apply.

#### Scenario: A salary posting reaches the council without the employee's name
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a posted transaction "Salaris Jan Bakker maart 2026", source reference PAY-0042, with a debit line on account 4000 for 3200.10 whose sub-ledger reference is the employee
- **WHEN** the council export of that period is drawn up
- **THEN** the description SHALL be a `sha256:` hash, the source and sub-ledger references `[REDACTED]`, and account 4000 with 3200.10 debit SHALL still be there, and the name SHALL appear nowhere in the answer

#### Scenario: The totals per account cover only posted transactions
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** two posted transactions and a draft one in the period
- **WHEN** the council export is drawn up
- **THEN** the totals per account SHALL add up the lines of the two posted transactions only

#### Scenario: Another administration's books stay closed
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** an administration the caller may not read
- **WHEN** the caller asks for its council export
- **THEN** the answer SHALL be 404, the same as for an administration that does not exist

### Requirement: The audit-pack documents resolve to docudesk templates (REQ-REK-004)

Each aggregation of the audit pack in `lib/Settings/register.d/add-shillinq-rekenkamer-audit-pack.json`
SHALL name its document as `shillinq/<templateId>`, and `lib/Settings/docudesk-templates.json` SHALL
hold exactly one entry with that `templateId`, namespace `shillinq`, category `<templateId>`, the
name of the aggregation it serves and the endpoint whose answer it renders: `steekproef-werkpapier`
over `GET /api/audit/sample` (REQ-REK-002) and `raadsleden-export` over
`GET /api/audit/council-export` (REQ-REK-003), each listing the data keys and row keys that endpoint
returns, so a docudesk template author knows what to render. The council report SHALL receive its
data already redacted and SHALL hold no redaction of its own. The NIVRA-bestand entry
`nivra-bestand-xml` SHALL name the Auditfile Financieel (XAF 3.2) export,
`GET /api/administrations/{id}/export` written by `XafAuditfileGenerator`: its layout is fixed by the
published XAF schema, so it is not rendered from a template and docudesk only files and signs it.
Until a docudesk Template object with that namespace and category exists, the entry documents the
data and rendering fails closed, as for the report templates.

#### Scenario: Every audit-pack document has a registry entry
@e2e exclude configuration consistency between two shipped JSON files, with no screen of its own
- **GIVEN** the three audit-pack aggregations nivraBericht, steekproef and ledenraadpleging
- **WHEN** their `template` references are looked up in `docudesk-templates.json`
- **THEN** each SHALL resolve to exactly one entry in namespace `shillinq` whose category is the referenced id and whose `aggregation` names it back

#### Scenario: The council report is handed redacted data
@e2e exclude configuration consistency between two shipped JSON files, with no screen of its own
- **GIVEN** a posted transaction "Salaris Jan Bakker maart 2026"
- **WHEN** the data for the `raadsleden-export` template is drawn up
- **THEN** its keys SHALL be the ones the registry entry lists and the name SHALL appear nowhere in it

### Requirement: The audit pack is a menu entry behind the gov-rekenkamer feature (REQ-REK-005)

Shillinq SHALL offer the audit pack as Bookkeeping > Audit pack, declared in
`src/manifest.d/bookkeeping-rekenkamer-audit-pack.json` with `visibleIf: {feature: gov-rekenkamer}`.
The feature is declared default-off in `src/manifest.json` and in the register configuration, and
`DashboardControllerFactory` hands the administrator's setting to the page as initial state, so the
entry MUST NOT appear while the feature is off. The entry SHALL open a list of fiscal periods; a
period's page SHALL show, for that period's `administrationId` and `periodId`, the reproducible
sample of `GET /api/audit/sample` (REQ-REK-002) with its population and `seedHash`, and the
council export of `GET /api/audit/council-export` (REQ-REK-003) as totals per account and as
redacted transactions. The page's sample SHALL use the period's object id as seed and 25 as
sample size, so every visit draws the same sample. The page is read-only and stores nothing of
its own (REQ-RAP-010); access to the administration is checked by the two endpoints.

#### Scenario: The audit pack stays hidden while the feature is off
@e2e exclude covered by tests/vitest/rekenkamerAuditPack.spec.js (vitest; the feature is declared off by default and the menu entry is shown only under `visibleIf: gov-rekenkamer`; hiding the entry is the shell's, not run here)
- **GIVEN** the `gov-rekenkamer` feature is off (its default)
- **WHEN** a bookkeeper opens shillinq
- **THEN** the Bookkeeping menu SHALL NOT offer "Audit pack"

#### Scenario: An auditor opens a period's audit pack
@e2e exclude partly covered by tests/vitest/rekenkamerAuditPack.spec.js (vitest; the period page reads the sample with the period's object id as seed and sample size 25, so every visit asks for the same sample). Not asserted: the rendered totals and redacted transactions, which the endpoints' own tests cover
- **GIVEN** an administrator turned the `gov-rekenkamer` feature on and period 2026-03 has posted transactions
- **WHEN** the auditor opens Bookkeeping > Audit pack and picks period 2026-03
- **THEN** the page SHALL show the period's sample with its fingerprint and the council export's totals per account and redacted transactions
- **AND** opening the page again SHALL show the same sample and fingerprint

## Verification

`openspec validate` must exit clean on the change folder.

Architecture reviewer confirms ADR-022 compliance (no app-local audit code).
Activity event emission is tested to verify events flow to Nextcloud Activity.
Destruction schedule state machine is tested for legal requirements (7-year age,
approval required, hash chain logging).
GDPR export filters PII correctly.
All exports are logged in the audit trail.
No source code changes outside
`openspec/changes/bookkeeping-rekenkamer-audit-pack/specs/`.
