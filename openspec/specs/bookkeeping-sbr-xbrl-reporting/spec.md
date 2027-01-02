---
status: done
---

# Spec: bookkeeping-sbr-xbrl-reporting

**Status:** proposed
**Scope:** shillinq
**Tier:** T3 (regulatory reporting + compliance)
**Depends on:** `../add-shillinq-bookkeeping-foundation/specs/bookkeeping-general-ledger/spec.md` (T1 GL),
`../add-shillinq-chart-of-accounts/specs/bookkeeping-chart-of-accounts/spec.md` (T2 chart mapping)

## Purpose

This specification defines the requirements for bookkeeping sbr xbrl reporting in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-SBR-001: SBR / XBRL reporting capability SHALL be declared as `XBRLTaxonomy` + `SBRDocumentType` + `XBRLMapping` registers

The system SHALL satisfy this requirement: SBR / XBRL reporting capability SHALL be declared as `XBRLTaxonomy` + `SBRDocumentType` + `XBRLMapping` registers.

Standard Business Reporting (SBR) and XBRL (eXtensible Business
Reporting Language) compliance for Dutch financial institutions is
REQUIRED per Belastingdienst regulations (annual financial statement
and tax filing). Shillinq MUST express the SBR/XBRL surface as three
new registers in `lib/Settings/shillinq_register.json` per ADR-024:

- `XBRLTaxonomy` — official XBRL GL (General Ledger) taxonomy versions
  published annually by Belastingdienst (e.g. XBRL GL 2026,
  2025); includes taxonomy identifier, name, publication date,
  taxonomy version code, and effective date.
- `SBRDocumentType` — defines SBR filing types (annual financial
  statement, tax filing); includes applicable entity types,
  submission deadline, filing rules, Belastingdienst endpoint, and
  auth method.
- `XBRLMapping` — transformation rules mapping Shillinq `Account`
  codes to XBRL GL taxonomy concepts (source account UUID → target
  XBRL concept URI).

No app-local XBRL generation service, no parallel `Reporting*` table.
Per ADR-031, all mapping and validation is declarative (schema
fields + aggregations) or config-driven.

#### Scenario: Reviewer confirms no custom XBRL service classes

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/XBRL*.php`,
  `lib/Service/SBR*.php`, `lib/Service/Reporting*.php`
- **THEN** no such classes SHALL exist.

@e2e exclude covered by tests/Unit/Scenario/NoEmbeddedBankingCodeScenariosTest.php::testNoCustomXbrlSbrOrReportingServiceClasses (phpunit)

#### Scenario: Three registers declared in register.json
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testTheBaseRegisterFileDeclaresTheThreeXbrlSchemas (phpunit)

- **GIVEN** `lib/Settings/shillinq_register.json` and
  `lib/Settings/register.d/bookkeeping-sbr-xbrl-reporting.json`
- **WHEN** inspected for schema declarations
- **THEN** the register file MUST contain the `XBRLTaxonomy` and `XBRLMapping`
  schema keys, and the fragment MUST contain `SBRDocumentType` (declared once,
  not repeated in the register file).

### REQ-SBR-002: The `XBRLTaxonomy` schema SHALL declare official taxonomy versions

The system SHALL satisfy this requirement: The `XBRLTaxonomy` schema SHALL declare official taxonomy versions.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `taxonomyId` | string | Yes | Unique identifier (e.g., `xbrl-gl-2026`) |
| `name` | string | Yes | Human-readable name (e.g., "XBRL GL 2026 — Belastingdienst") |
| `taxonomyVersion` | string | Yes | Official version code (e.g., `2026-01`) |
| `publicationDate` | date | Yes | Date published by Belastingdienst |
| `effectiveDate` | date | Yes | Date taxonomy becomes effective |
| `expiryDate` | date | No | Date taxonomy is superseded (null = active indefinitely) |
| `status` | enum | Yes | One of `active`, `archived`, `deprecated` |
| `description` | string | No | Regulatory reference (e.g., Handboek reference) |

Schema.org annotation: `schema:Thing`.

#### Scenario: Schema accepts a 2026 XBRL GL record

- **GIVEN** the schema
- **WHEN** `{taxonomyId: "xbrl-gl-2026", name: "XBRL GL 2026", taxonomyVersion: "2026-01", publicationDate: "2025-12-15", effectiveDate: "2026-01-01", status: "active"}` is saved
- **THEN** validation MUST pass.

@e2e exclude covered by tests/Unit/Scenario/MinimalSchemaPayloadScenariosTest.php::testTheScenarioPayloadPassesAndEachRequiredFieldIsNeeded (phpunit)

#### Scenario: Multiple taxonomy versions coexist

- **GIVEN** both XBRL GL 2026 and XBRL GL 2025 are registered with
  `status: "active"`
- **WHEN** an operator selects the active taxonomy for an
  administration at fiscal year start
- **THEN** both versions MUST remain available for historical
  reference and prior-year filings.
@e2e exclude covered in part by tests/Unit/Service/Sbr/XbrlTaxonomyLookupTest.php::testTheLatestEffectiveTaxonomyCarryingTheEntryPointWins (phpunit: with several taxonomy versions registered, the lookup picks the latest effective one carrying the entry point for the period, and skips archived ones). Not asserted: an operator choosing the active taxonomy for an administration at fiscal year start

### REQ-SBR-003: The `SBRDocumentType` schema SHALL declare filing types and rules

The system SHALL satisfy this requirement: The `SBRDocumentType` schema SHALL declare filing types and rules.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `name` | string | Yes | Human-readable filing name (e.g., "Jaarverslag") |
| `code` | string | Yes | Unique code (e.g., `JAARVERSLAG`, `BELASTINGAANGIFTE`) |
| `description` | string | No | Filing description and regulatory reference |
| `applicableEntityTypes` | array of string | Yes | Entity types requiring this filing (e.g., `["BV", "NV", "Eenmanszaak"]`) |
| `filingDeadline` | date | Yes | Regulatory deadline (e.g., 2026-05-31 for annual report) |
| `requiredFields` | array of string | No | Mandatory GL accounts or data elements (e.g., `["assets", "liabilities", "revenue"]`) |
| `submissionEndpoint` | string | Yes | Belastingdienst / DNB endpoint URL |
| `authMethod` | string | Yes | Authentication scheme (e.g., `oauth2`, `mutual-tls`, `pki-cert`) |
| `status` | enum | Yes | One of `active`, `draft`, `archived` |
| `administrationId` | string | Yes | FK to administration (filing applies per administration) |

Schema.org annotation: `schema:Thing`.

#### Scenario: Annual report type is properly defined
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testTheAnnualReportDocumentTypePassesAndNeedsItsFilingFields (phpunit)

- **GIVEN** the schema
- **WHEN** `{name: "Jaarverslag", code: "JAARVERSLAG", applicableEntityTypes: ["BV", "NV"], filingDeadline: "2026-05-31", submissionEndpoint: "https://belastingdienst.nl/xbrl-filing/submit", authMethod: "oauth2", status: "active", administrationId: "adm-1"}` is saved
- **THEN** validation MUST pass.

#### Scenario: Filing deadline alerts trigger per administration
@e2e exclude covered by tests/Unit/Scenario/SbrFilingDeadlineAndWebhookScenariosTest.php::testTheDeadlineAlertFiresThirtyDaysBeforeTheDeadline and ::testTheDeadlineNotificationIsScheduledOnTheCalculationAndNamesTheDeadline (phpunit). Not asserted: the per-administration entity-type match

- **GIVEN** an `SBRDocumentType` with `filingDeadline: 2026-05-31`
- **WHEN** the administration's entity type matches
  `applicableEntityTypes`
- **THEN** a fiscal-year event MUST surface the deadline (triggered
  at `today = filingDeadline - 30 days`).

### REQ-SBR-004: The `XBRLMapping` schema SHALL map accounts to XBRL GL concepts

The system SHALL satisfy this requirement: The `XBRLMapping` schema SHALL map accounts to XBRL GL concepts.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `sourceAccountId` | string | Yes | FK to `Account` UUID |
| `targetXBRLConcept` | string | Yes | XBRL GL concept URI (e.g., `http://xbrl.gl/concept/CurrentAssets`) |
| `taxonomyVersion` | string | Yes | FK to `XBRLTaxonomy.taxonomyVersion` (mappings are version-specific) |
| `mappingDate` | date | Yes | Date mapping was established |
| `status` | enum | Yes | One of `active`, `archived`, `pending-review` |
| `notes` | string | No | Mapping rationale or special cases |

Schema.org annotation: `schema:Thing`.

#### Scenario: Account 1000 maps to CurrentAssets

- **GIVEN** `Account` with `accountNumber: "1000"` exists
- **WHEN** a mapping is created with `targetXBRLConcept: "http://xbrl.gl/concept/CurrentAssets"` and `taxonomyVersion: "2026-01"`
- **THEN** validation MUST pass; the mapping MUST persist for GL
  validation checks.
<!-- @e2e exclude covered by tests/Unit/Service/XbrlMappingRegisterSchemaTest.php::testAccount1000MapsToCurrentAssets and ::testAMappingWithoutItsTaxonomyVersionIsRefused (phpunit) — a mapping of account 1000 to http://xbrl.gl/concept/CurrentAssets for taxonomy 2026-01 passes the merged XBRLMapping schema; one without its taxonomy version is refused -->

#### Scenario: Mapping version tracks taxonomy updates

- **GIVEN** XBRL GL 2025 and 2026 are both active
- **WHEN** an account is mapped to different XBRL concepts in 2025
  vs. 2026
- **THEN** both mapping versions MUST coexist with their respective
  `taxonomyVersion` field values.

### REQ-SBR-005: SBR document lifecycle SHALL be declarative via `x-openregister-lifecycle`

`SBRDocumentType` MUST declare an `x-openregister-lifecycle` block
with the following state machine:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `validated` | operator validation request | GL completeness check (REQ-SBR-007) MUST pass |
| `validated` | `submitted` | operator submission | none — prepare XBR outbound contract (filing-ready) |
| `submitted` | `approved` | webhook event from Belastingdienst | none — submission accepted by authority |
| `submitted` | `rejected` | webhook event from Belastingdienst | none — authority rejection; reason recorded |
| `validated` | `draft` | operator revert | none — returns to editing |
| `rejected` | `validated` | operator remediation | none — revalidates per REQ-SBR-007 |

The lifecycle MUST NOT attempt to call Belastingdienst's submission
endpoint; the contract is declared (endpoint URL, auth scheme,
required fields) but outbound submission is T4 scope.

#### Scenario: Validation enforces GL completeness

- **GIVEN** a draft SBR document and an incomplete GL (unmapped
  accounts)
- **WHEN** the operator requests validation
- **THEN** the transition to `validated` MUST fail; an error MUST
  name the unmapped accounts.
@e2e exclude covered in part by tests/Unit/Settings/SbrValidationGuardTest.php::testValidatingNeedsFullMappingCoverageAndABalancedLedger (phpunit: the register declares the draft to validated transition with a guard that unmappedAccountCount equals 0 and a second that glBalanceDelta equals 0, each reading a declared aggregation and carrying an error message). Not asserted: OpenRegister running the guard against a ledger, and the unmapped accounts listed to the operator

#### Scenario: Submission prepares filing contract

- **GIVEN** a `validated` SBR document
- **WHEN** the operator clicks "Submit"
- **THEN** the document MUST transition to `submitted`; the filing
  contract (GL snapshot, mapping rules, XBRL metadata) MUST be
  prepared for T4 outbound processing; no actual submission occurs
  in T3.
@e2e exclude covered in part by tests/Unit/Settings/SbrValidationGuardTest.php::testOnlyAValidatedDocumentCanBeSubmitted (phpunit: the submit transition runs from validated to submitted only). Not asserted: the filing contract content (GL snapshot, mapping rules, XBRL metadata) and the Submit button

#### Scenario: Webhook from Belastingdienst updates filing status
@e2e exclude covered in part by tests/Unit/Scenario/SbrFilingDeadlineAndWebhookScenariosTest.php::testTheWebhookOutcomesMoveASubmittedDocumentAndAreAudited (phpunit: the approve and reject transitions leave submitted, and the type is audited). Not asserted: the inbound webhook endpoint and its payload log

- **GIVEN** a `submitted` document
- **WHEN** Belastingdienst's webhook posts `{status: "approved", filingId: "..."}`
- **THEN** the document MUST transition to `approved`; the webhook
  payload MUST be logged for audit trail.

### REQ-SBR-006: Pre-filing validation SHALL enforce GL completeness, mapping coverage, and mandatory fields

The system SHALL satisfy this requirement: Pre-filing validation SHALL enforce GL completeness, mapping coverage, and mandatory fields.

Before transitioning an SBR document to `validated`, the following
checks MUST run as `x-openregister-aggregations` predicates:

1. **GL Completeness**: All GL entries in the reporting period MUST be
   assigned to accounts with active `XBRLMapping` entries matching the
   selected `XBRLTaxonomy.taxonomyVersion`. Unmapped accounts MUST be
   flagged (error, blocks validation).

2. **Mapping Coverage**: All active `Account` records in the chart of
   accounts MUST have at least one `XBRLMapping` entry for the active
   taxonomy version (warning; operator can override with justification).

3. **Mandatory Fields**: `FiscalYear.startDate` and `.endDate` MUST be
   set, `Administration.businessYear` MUST match the fiscal year,
   `SBRDocumentType.applicableEntityTypes` MUST include the entity's
   business type.

4. **GL Balance Check**: Total GL debits MUST equal total GL credits
   per the standard GL invariant (REQ-GL-001).

No PHP `Validator` class; all checks are aggregations defined in
`lib/Settings/shillinq_register.json` on the `SBRDocumentType`
lifecycle.

#### Scenario: Unmapped account blocks validation
@e2e exclude covered by ImportPipelineServiceTest::testUnmappedAccountBlocksValidation (phpunit): validation answers valid false with an account-unmapped error naming the source account.

- **GIVEN** a GL entry posted to account `5500` (Other Expenses)
  which has no `XBRLMapping` entry
- **WHEN** an operator requests validation
- **THEN** the transition to `validated` MUST fail; the error MUST
  list account `5500` and the missing mapping.

#### Scenario: All accounts mapped permits validation

- **GIVEN** GL has 50 entries across 20 accounts, all 20 accounts
  have active `XBRLMapping` entries
- **WHEN** an operator requests validation
- **THEN** the validation MUST pass; the document MUST transition to
  `validated`.
@e2e exclude covered in part by tests/Unit/Settings/SbrValidationGuardTest.php::testValidatingNeedsFullMappingCoverageAndABalancedLedger (phpunit: validation is allowed only through the two guards, which pass at zero unmapped accounts and a zero ledger delta). Not asserted: OpenRegister evaluating them for 20 mapped accounts

#### Scenario: Mandatory fields enforce proper setup

- **GIVEN** a `FiscalYear` with no `startDate`
- **WHEN** an operator requests validation of an SBR document
  referencing that fiscal year
- **THEN** validation MUST fail with "Fiscal year start date
  required".

### REQ-SBR-007: XBRL mapping validation SHALL be pre-filing aggregation, not imperative

The system SHALL satisfy this requirement: XBRL mapping validation SHALL be pre-filing aggregation, not imperative.

Mapping validation is performed via aggregations that answer: "For
this FiscalYear and XBRLTaxonomy version, is every GL account
covered?" The aggregation MUST:

- Query all active `Account` records in the chart.
- For each account, check for an `XBRLMapping` entry with
  `status: "active"` and matching `taxonomyVersion`.
- Return a list of uncovered accounts (if any) or pass (if all covered).

The check is idempotent and side-effect-free; no service maintains
state.

#### Scenario: Aggregation returns uncovered accounts

- **GIVEN** 25 accounts in the chart, 24 with active mappings
- **WHEN** the aggregation is invoked
- **THEN** it MUST return a list containing 1 account UUID
  (unmapped).
@e2e exclude covered in part by tests/Unit/Settings/SbrValidationGuardTest.php::testTheUnmappedCountLooksForActiveAccountsWithoutAnActiveMappingForTheVersion (phpunit: unmappedAccountCount is a count over active accounts that have no active XBRLMapping for the document's taxonomy version). Not asserted: running it on 25 accounts and getting 1 back; the list of uuids is the separate unmappedAccountList aggregation

#### Scenario: Aggregation passes with full coverage

- **GIVEN** 25 accounts in the chart, all 25 with active mappings
- **WHEN** the aggregation is invoked
- **THEN** it MUST return an empty list (all accounts covered).
@e2e exclude covered in part by tests/Unit/Settings/SbrValidationGuardTest.php::testTheUnmappedCountLooksForActiveAccountsWithoutAnActiveMappingForTheVersion (phpunit: the unmapped count is declared over active accounts without an active mapping, so full coverage counts zero). Not asserted: running it on 25 mapped accounts

### REQ-SBR-008: Filing deadline notifications SHALL alert operators before regulatory deadline

The system SHALL satisfy this requirement: Filing deadline notifications SHALL alert operators before regulatory deadline.

For each `SBRDocumentType` where the entity's business type matches
`applicableEntityTypes`, a notification MUST fire 30 days before
`filingDeadline` (using OR's notification engine or the shared
`bookkeeping-notifications` capability if available).

The notification MUST include: document type name, deadline date,
filing URL, and a link to the SBR document draft page.

#### Scenario: Notification fires 30 days before deadline

- **GIVEN** an `SBRDocumentType` with `filingDeadline: 2026-05-31`
- **WHEN** the date ticks to `2026-05-01`
- **THEN** an operator notification MUST be dispatched naming the
  filing type, deadline, and link to draft the document.

#### Scenario: No notification if deadline passed

- **GIVEN** today is `2026-06-01` (past the deadline)
- **WHEN** checking notification state
- **THEN** no notification MUST fire.

### REQ-SBR-009: Manifest navigation SHALL expose XBRL Taxonomy, SBR Documents, and Mapping Validation

`src/manifest.json` MUST declare three new top-level navigation
entries:

1. **XBRL Taxonomies** (`type: index` + `type: detail`)
   - List view: filterable by `status` (active/archived), sortable by
     `publicationDate`.
   - Detail view: shows `XBRLTaxonomy` fields and a linked list of
     accounts currently mapped to this version.

2. **SBR Documents** (`type: index` + `type: detail`)
   - List view: filterable by `status` (draft/validated/submitted/approved/rejected),
     sortable by `filingDeadline`.
   - Detail view: shows lifecycle state, validation status, mapping
     coverage %, GL completeness check, and a "Submit" button
     (disabled until validated).

3. **Mapping Validation** (`type: index` + `type: detail`)
   - Index: aggregation query showing account coverage % for the
     active taxonomy version; highlights uncovered accounts.
   - Detail: account → XBRL concept mapping visualization; "Review
     & Fix" workflow for uncovered accounts.

All three pages MUST use schema-driven CRUD (`CnIndexPage` +
`CnDetailPage` from `@conduction/nextcloud-vue`); no custom
components.

#### Scenario: XBRL Taxonomies list is sortable

- **GIVEN** the manifest navigation
- **WHEN** the operator clicks "XBRL Taxonomies"
- **THEN** an index page MUST load with all `XBRLTaxonomy` records;
  columns: name, version, effective date, status; sort by date ↑/↓.

#### Scenario: SBR Documents detail shows lifecycle state

- **GIVEN** a `SBRDocumentType` in `validated` state
- **WHEN** the operator opens the detail page
- **THEN** the state MUST display as a badge; GL completeness check
  MUST show "✓ Pass"; the "Submit" button MUST be enabled.

#### Scenario: Mapping Validation highlights coverage gaps

- **GIVEN** the chart has 25 accounts; 24 have mappings
- **WHEN** the operator opens "Mapping Validation"
- **THEN** the index MUST show "Coverage: 96%"; account view MUST
  highlight the 1 unmapped account in red.

## Verification

`openspec validate` must exit clean on the change folder. Dutch
regulatory bookkeeper peer review (e.g. via Belastingdienst
compliance checklist) confirms the filing flow matches Dutch SBR
requirements. Architecture reviewer confirms ADR-031 compliance (no
app-local XBRL service; lifecycle declarative; manifest carries
navigation). No source code changes outside `openspec/changes/bookkeeping-sbr-xbrl-reporting/`.

### Requirement: Annual accounts produce their KvK XBRL instance (REQ-TDF-002)

The `sbr-xbrl` report SHALL produce an `XbrlInstance` from a posted
financial statement, mapping its figures through the XBRL mappings onto the
KvK entry point for the statement's size class, with the XML and its hash
stored and downloadable from the SBR filings page.

#### Scenario: A controller generates the SBR annual accounts

- GIVEN the posted 2025 financial statement of Voorbeeld Bouw B.V., size class small
- WHEN the controller generates the report SBR/XBRL-deponering
- THEN the SBR filings page lists a draft instance for 2025 with filing type kvk-deponering and a downloadable XBRL file

### Requirement: An instance is validated against its entry point before submission (REQ-TDF-003)

The `validate` transition of `XbrlInstance` SHALL be refused, naming each
failing item, when the instance lacks a required concept of its entry
point, its period or identifier is missing, its totals do not add up, or no
taxonomy record is effective for its period.

#### Scenario: A missing required fact blocks validation
@e2e exclude covered by tests/Unit/Service/Sbr/XbrlInstanceCheckTest.php::testAMissingEquityConceptIsNamed and tests/Unit/Guard/XbrlInstanceValidationGuardTest.php::testEveryFailingItemIsNamedInTheRefusal (phpunit)

- GIVEN a draft annual accounts instance without the concept for equity
- WHEN the controller presses Validate
- THEN validation is refused naming the missing equity concept

### Requirement: Submission hands the instance to integriq and follows its reports (REQ-TDF-004)

The `submit` transition of `XbrlInstance` SHALL store the instance and hand
it to integriq's connector for the `digipoort-sbr` source, with no network
call from shillinq. The instance SHALL move to submitted only on
integriq's delivery report, recording the Digipoort reference, and to
accepted or rejected on the recipient's outcome, recording the errors on
rejection. Without integriq's connector the transition MUST be refused, and
the `digipoort-sbr` connection SHALL report its state daily instead of
being declared not available.

#### Scenario: A rejected filing shows why

- GIVEN a submitted VAT instance
- WHEN integriq reports the Belastingdienst's outcome as rejected with an error code and its text
- THEN the SBR filing page shows state rejected with that code and text
- AND the instance can be reopened and corrected

#### Scenario: The external connections page tells the truth

- GIVEN integriq installed without a Digipoort connector bound
- WHEN an administrator reads the Digipoort SBR row on the external connections page
- THEN it reads simulated, not configured
