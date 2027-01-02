---
status: done
---

# Spec: bookkeeping-schatkistbankieren

**Status:** proposed
**Scope:** shillinq
**Tier:** T2 (compliance + operations)
**Depends on:** `../add-shillinq-bookkeeping-foundation/specs/bookkeeping-chart-of-accounts/spec.md` (T1 chart of accounts),
`./bookkeeping-audit-trail/spec.md` (T2 audit trail)

## Purpose

This specification defines the requirements for bookkeeping schatkistbankieren in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-SCHATKIST-001: Treasury banking compliance SHALL be declared as `TreasuryAccount` + `BankingRule` + `ComplianceReport` registers

Treasury banking compliance MUST be expressed as three new registers in
`lib/Settings/shillinq_register.json` per ADR-024:

- `TreasuryAccount` — treasury master-list account (IBAN, compliance classification,
  admin scoping, approval status).
- `BankingRule` — configurable compliance criteria (IBAN format, segregation,
  approval requirements, reporting obligations).
- `ComplianceReport` — periodic compliance snapshot (compliance score,
  criteria match status, regulatory export status).

Activating a `TreasuryAccount` MUST trigger evaluation of all applicable
`BankingRule` criteria. No custom database tables, no parallel storage. Per ADR-022,
every register consumes OR's audit-trail-immutable and RBAC abstractions.

#### Scenario: Reviewer confirms no parallel treasury account table

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes or `appinfo/info.xml` table
  declarations naming `treasury_account`, `banking_rule`, `compliance_report`,
  or `schatkist_*`
- **THEN** no such classes or declarations SHALL exist.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testTheAppOwnsNoDatabaseLayerForAnyDomain (phpunit)

#### Scenario: Treasury account references chart-of-accounts entry

- **GIVEN** T2 is live and a `TreasuryAccount` with IBAN `NL91ABNA0417164300` is created
- **WHEN** it is linked to an `Account` marked as treasury-eligible
- **THEN** the account reference MUST resolve via OR's relation engine.

### REQ-SCHATKIST-002: The `TreasuryAccount` schema SHALL declare a fixed minimum field set

The system SHALL satisfy this requirement: The `TreasuryAccount` schema SHALL declare a fixed minimum field set.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `accountNumber` | string | Yes | Stable identifier (per administration) |
| `iban` | string | Yes | Full Dutch IBAN (validated per NL format) |
| `bic` | string | No | BIC / SWIFT code |
| `bankName` | string | No | Bank name for display |
| `accountName` | string | Yes | Treasury account label (e.g., "Schatkistrekening 2026") |
| `description` | string | No | Business purpose and governance notes |
| `complianceClassification` | enum | Yes | One of `master-list`, `subsidiary`, `suspense`, `temporary` |
| `masterListStatus` | enum | Yes | One of `active`, `pending-review`, `blocked`, `archived` |
| `administrationId` | string | Yes | FK to the administration owning the account |
| `linkedAccountNumber` | string | No | FK to `Account.accountNumber` for GL classification |
| `requiresApproval` | boolean | Yes (default true) | Whether activation requires CFO/treasurer approval |
| `approvalStatus` | enum | Yes | One of `not-required`, `pending`, `approved`, `rejected` |
| `lifecycleState` | enum | Yes | One of `draft`, `configured`, `active`, `monitored`, `compliant`, `suspended`, `archived` |

Schema.org annotation: `schema:BankAccount` (per shillinq config.yaml `rules.specs`).

#### Scenario: Schema validator accepts a minimal treasury account

- **GIVEN** the schema
- **WHEN** `{accountNumber:"TR-NL-001", iban:"NL91ABNA0417164300", accountName:"Schatkistrekening 2026", complianceClassification:"master-list", masterListStatus:"active", administrationId:"adm-1", lifecycleState:"draft"}` is saved
- **THEN** validation MUST pass; IBAN format MUST be validated against Dutch IBAN regex.

@e2e exclude covered by tests/Unit/Scenario/BookkeepingSchemaScenariosTest.php::testMinimalTreasuryAccountIsAccepted (phpunit)

#### Scenario: Schema rejects invalid IBAN

- **GIVEN** the schema
- **WHEN** `{iban:"NL91ABNA04171643"}` (incomplete) is saved
- **THEN** validation MUST fail with an "invalid IBAN format" error.

@e2e exclude covered by tests/Unit/Scenario/BookkeepingSchemaScenariosTest.php::testIncompleteIbanIsRefused (phpunit)

### REQ-SCHATKIST-003: The `BankingRule` schema SHALL declare configurable compliance criteria

The system SHALL satisfy this requirement: The `BankingRule` schema SHALL declare configurable compliance criteria.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `ruleNumber` | string | Yes | Stable identifier (e.g., "rule-iban-format") |
| `name` | string | Yes | Human-readable rule name (e.g., "Dutch IBAN Format") |
| `description` | string | No | Detailed rule description and rationale |
| `ruleType` | enum | Yes | One of `iban-format`, `segregation`, `approval-required`, `transaction-limit`, `reporting-period` |
| `evaluationCriteria` | object | Yes | Criteria payload (varies by ruleType; see scenarios) |
| `severity` | enum | Yes | One of `informational`, `warning`, `blocking` |
| `isActive` | boolean | Yes | Whether this rule is enforced in the administration |
| `administrationId` | string | Yes | FK to administration (enables per-org rule customization) |

Schema.org annotation: custom (`schatkist:BankingRule`).

#### Scenario: IBAN format rule validates Dutch IBAN pattern
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testAllRulesPassReturnsTrue (phpunit)

- **GIVEN** a `BankingRule` with `ruleType=iban-format` and `evaluationCriteria: { pattern: "^NL[0-9]{2}[A-Z]{4}[0-9]{10}$" }`
- **WHEN** a `TreasuryAccount` with IBAN `NL91ABNA0417164300` is evaluated
- **THEN** the rule MUST match, so `ComplianceValidator::isCompliant` returns true; a malformed IBAN (`NL91ABNA04171643`) MUST fail it (`testIbanFormatFailureBlocksActivation`).

#### Scenario: Segregation rule prevents duplicate IBANs within administration
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testTheDuplicateIbanDenialIsLoggedWithBothAccountsTheIbanAndTheAdministration (phpunit)

- **GIVEN** a `BankingRule` with `ruleType=segregation` and `evaluationCriteria: { checkDuplicates: true }`
- **AND** a `TreasuryAccount` with IBAN `NL91ABNA0417164300` already exists
- **WHEN** a second account with the same IBAN is configured
- **THEN** the rule MUST fail with a "duplicate IBAN in administration" error.

#### Scenario: Approval-required rule gates activation

- **GIVEN** a `BankingRule` with `ruleType=approval-required` and `evaluationCriteria: { requiresTreasurerApproval: true }`
- **AND** a `TreasuryAccount` marked `requiresApproval: true`
- **WHEN** an operator attempts to activate it without approval
- **THEN** the activation MUST fail with an "approval required" error.

@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testApprovalRequiredFailureBlocksActivation (phpunit)

### REQ-SCHATKIST-004: `TreasuryAccount` SHALL declare a declarative draft → configured → active → monitored → compliant lifecycle

`TreasuryAccount` MUST declare an `x-openregister-lifecycle` block with
the following states + transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `configured` | operator configure | none |
| `configured` | `active` | operator activate (or auto if approval policy = `not-required`) | Multi-criteria compliance check per REQ-SCHATKIST-005 |
| `active` | `monitored` | scheduled monitoring job or operator trigger | all active `BankingRule` criteria pass |
| `monitored` | `compliant` | compliance officer sign-off | audit trail per T2 spec |
| `active` | `suspended` | compliance failure or policy change | rule failure recorded |
| `suspended` | `active` | remediation + re-activation | all rules pass again |
| `configured` | `archived` | operator action | none |
| `active` | `archived` | operator action | none |

No PHP service implements transitions. Per ADR-031 and T1 patterns, the lifecycle
is declared in the schema.

#### Scenario: Activating a treasury account with passing compliance rules
@e2e exclude partly covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testAllRulesPassReturnsTrue (phpunit: activation is allowed when every active rule passes). Not asserted: the account state becoming `active` and the ComplianceReport being written, which need OpenRegister.

- **GIVEN** a `TreasuryAccount` in state `configured` with valid IBAN
- **AND** all active `BankingRule` criteria pass
- **WHEN** the operator activates it
- **THEN** the account state MUST become `active`; **AND** a `ComplianceReport` MUST be generated
  recording all rule-evaluation results; **AND** the audit trail MUST record the transition.

#### Scenario: Activation fails when compliance rules fail
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testSegregationRuleDetectsDuplicateIbanInAdministration (phpunit)

- **GIVEN** a `TreasuryAccount` with a segregation-rule violation (duplicate IBAN)
- **WHEN** the operator attempts to activate
- **THEN** the transition MUST fail with a "segregation rule violation" error; **AND** the
  account MUST remain `configured`.

### REQ-SCHATKIST-005: Treasury account activation SHALL enforce multi-criteria compliance precondition with declarative rule evaluation

The system SHALL satisfy this requirement: Treasury account activation SHALL enforce multi-criteria compliance precondition with declarative rule evaluation.

When a `TreasuryAccount` transitions from `configured → active`, the lifecycle
engine MUST evaluate ALL active `BankingRule` records applicable to that administration
per REQ-SCHATKIST-003. Evaluation is a declarative precondition check:

- If ALL applicable rules PASS, activation proceeds and a `ComplianceReport` is generated.
- If ANY rule FAILS, activation is blocked and the failure is recorded in a compliance audit event.

If conditional multi-criteria preconditions cannot be expressed declaratively,
the shape-neutral fallback per ADR-031 exception is a single-method
`OCA\Shillinq\Lifecycle\ComplianceValidator::isCompliant(...)` called *by*
the lifecycle engine.

#### Scenario: Multi-criteria check passes on IBAN format + segregation
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testMultiCriteriaCheckPassesOnIbanFormatAndSegregation (phpunit)

- **GIVEN** two active `BankingRule` records (IBAN format, segregation check)
- **AND** a `TreasuryAccount` with valid Dutch IBAN not duplicated in the administration
- **WHEN** the operator activates it
- **THEN** BOTH rules MUST be evaluated; the account MUST transition to `active`.

#### Scenario: Multi-criteria check fails on segregation only
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testMultiCriteriaCheckFailsOnSegregationOnly (phpunit)

- **GIVEN** two active rules (IBAN format, segregation)
- **AND** a `TreasuryAccount` with valid IBAN but matching an existing account
- **WHEN** the operator activates
- **THEN** the segregation rule MUST fail; the IBAN-format rule MAY pass, but activation
  MUST be blocked; the compliance event MUST cite the segregation failure.

### REQ-SCHATKIST-006: `ComplianceReport` SHALL declare compliance snapshots with automated scoring and regulatory export

`ComplianceReport` MUST be a register with the following fields:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `reportNumber` | string | Yes | Sequential identifier per administration |
| `reportPeriod` | string | Yes | Period identifier (e.g., "2026-Q1", "2026-01") |
| `generatedAt` | datetime | Yes | Report generation timestamp |
| `treasuryAccountId` | string | No | FK to `TreasuryAccount` (if single-account report); null if aggregated |
| `complianceScore` | number (0-100) | Yes (calculated) | Automated score from rule-match criteria |
| `criteriaResults` | array of object | Yes (calculated) | Per-rule evaluation result (rule number, pass/fail, severity) |
| `status` | enum | Yes | One of `draft`, `reviewed`, `approved-for-export`, `exported` |
| `regulatoryExportFormat` | enum | No | One of `csv-master-list`, `xml-regulatory`, `json-audit` (future expansion) |
| `regulatoryExportUri` | string | No | Storage URI of exported compliance report (docudesk FK contract) |
| `administrationId` | string | Yes | FK to administration |

The `complianceScore` and `criteriaResults` fields MUST be `x-openregister-calculations`
outputs (per ADR-031 — weighted rule-match aggregation). NO `ComplianceReportService.php`
or `ComplianceScoringService.php` classes — scoring is a calculation, not a service.

#### Scenario: Reviewer confirms no PHP compliance-report service
@e2e exclude not covered, spec drift: `lib/Service/ComplianceService.php` and `lib/Service/ComplianceExportService.php` match `lib/Service/Compliance*.php`, so the scan the scenario describes finds files.

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/Compliance*.php`, `lib/Service/Report*.php`
- **THEN** no such files SHALL exist; report generation and scoring are calculation extensions.

#### Scenario: Compliance score is auto-calculated from passing rules
@e2e exclude covered by tests/Unit/Lifecycle/Action/CreateComplianceReportActionTest.php::testFourPassingRulesOutOfFiveScoreEightyAndListAllFive (phpunit: five rule results with four passing give a score of 80, all five listed in order, status draft). The count of active BankingRule records and the 20 points per rule are not asserted: the score is the share of passing rules, which is the same number only while every rule weighs the same.

- **GIVEN** five active `BankingRule` records (each 20 points max), and four pass while one fails
- **WHEN** a `ComplianceReport` is generated
- **THEN** `complianceScore` MUST be 80 (4 passing rules × 20 points); `criteriaResults` MUST list
  all five rules with pass/fail status; `status` MUST be `draft`.

#### Scenario: Regulatory export captures all compliant accounts

- **GIVEN** a `ComplianceReport` with `reportPeriod="2026-Q1"` and `administrationId="adm-1"`
- **AND** three treasury accounts in state `compliant`
- **WHEN** the operator sets `regulatoryExportFormat="csv-master-list"` and triggers export
- **THEN** a CSV file MUST be generated with one row per account, columns including
  `accountNumber`, `iban`, `masterListStatus`, `complianceScore`, `lastCompliantDate`.

### REQ-SCHATKIST-007: Compliance metrics SHALL be declared as `x-openregister-aggregations`, not a PHP reporting service

Compliance metrics MUST be expressed as `x-openregister-aggregations` queries:

1. **By Administration + Period**: GROUP BY `(administrationId, reportPeriod)`
   aggregating `ComplianceReport.complianceScore` (sum, average), counting
   total + passing accounts, and computing compliance percentage.

2. **By Rule Type**: GROUP BY `ruleType` across all applicable rules, counting
   pass/fail per rule, identifying systematically failing rules requiring
   operator attention.

3. **Aging by Last Compliance**: GROUP BY `lastCompliantDate` bucket (0-30 days,
   31-60 days, 60+ days) to surface accounts requiring revalidation.

NO `ComplianceAggregationService.php`. Per ADR-031, aggregation engine handles
GROUP BY + metric computation.

#### Scenario: Reviewer confirms no aggregation service
@e2e exclude not covered, spec drift: `lib/Service/InnovatieboxAggregationService.php`, `SpendAggregation.php` and `VendorPerformanceAggregation.php` match `lib/Service/*Aggregation*.php`, so the scan the scenario describes finds files (none of them is a treasury aggregation).

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/*Aggregation*.php`, `lib/Service/*Metrics*.php`
- **THEN** no such files SHALL exist.

#### Scenario: Period-based aggregation reports compliance percentage

- **GIVEN** a `ComplianceReport` for `reportPeriod="2026-Q1", administrationId="adm-1"`
  with 8 compliant and 2 non-compliant accounts
- **WHEN** the aggregation query `GROUP BY administrationId, reportPeriod` is executed
- **THEN** the result MUST include `{ administrationId: "adm-1", period: "2026-Q1", totalAccounts: 10, compliantCount: 8, compliancePercentage: 80 }`.

### REQ-SCHATKIST-008: Treasury account transitions SHALL materialize audit trail events per T2 `bookkeeping-audit-trail`

The system SHALL satisfy this requirement: Treasury account transitions SHALL materialize audit trail events per T2 `bookkeeping-audit-trail`.

Every `TreasuryAccount` state transition (draft → configured → active → monitored
→ compliant) MUST generate an immutable audit trail event per the T2
`bookkeeping-audit-trail` specification. Events MUST include:

- Transition timestamp and actor (user ID from IUserSession)
- Before/after state
- Compliance rule-evaluation results (when transitioning to `active`/`monitored`)
- Any blocking reasons (when transitioning to `suspended`)

Audit trail is immutable per T2 spec; transitions are reversible (e.g., active → suspended),
but audit events are never deleted.

#### Scenario: Audit trail records compliance check on activation
@e2e exclude covered in part by tests/Unit/Scenario/SchatkistAuditedTransitionsScenariosTest.php::testActivatingAConfiguredAccountIsAnAuditedTransition (phpunit: activation is the declared configured to active transition on a schema with the audit trail on). Not asserted: the audit event payload, as OpenRegister writes it

- **GIVEN** a `TreasuryAccount` transitioning `configured → active`
- **WHEN** the transition succeeds with all rules passing
- **THEN** an audit event MUST be recorded with `{ timestamp, actor, beforeState: "configured", afterState: "active", complianceCheckResults: { rulesPassed: 5, rulesFailed: 0 } }`.

#### Scenario: Audit trail records blocking reason on suspension
@e2e exclude covered in part by tests/Unit/Scenario/SchatkistAuditedTransitionsScenariosTest.php::testSuspendingAnActiveAccountIsAnAuditedTransition (phpunit: suspension is the declared active to suspended transition on a schema with the audit trail on). Not asserted: the blocking reason in the audit event, as OpenRegister writes it

- **GIVEN** a `TreasuryAccount` transitioning `active → suspended` due to rule violation
- **WHEN** the transition occurs
- **THEN** an audit event MUST be recorded with `{ ..., blockingReason: "segregation-rule violation: duplicate IBAN detected" }`.

### REQ-SCHATKIST-009: Treasury banking compliance SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare:

- `Governance > Treasury Accounts` — `type: index` + `type: detail` on `TreasuryAccount`;
  detail page MUST surface lifecycle action buttons + link to linked `Account` +
  compliance status badge.
- `Governance > Banking Rules` — `type: index` + `type: detail` on `BankingRule`;
  detail page MUST surface rule evaluation criteria + severity level.
- `Governance > Compliance Reports` — `type: report` (or `type: index` fallback)
  bound to the compliance aggregations; display table MUST include `reportPeriod`,
  `administrationId`, `complianceScore`, `compliancePercentage`, `status`.

Rendering MUST use `@conduction/nextcloud-vue` generic components per ADR-024
Tier-4 — no bespoke Vue files.

#### Scenario: Treasury account index lists accounts with compliance status

- **GIVEN** the manifest declares the Treasury Accounts pages
- **WHEN** an operator opens `/index.php/apps/shillinq/treasury-accounts`
- **THEN** `CnIndexPage` MUST render columns including `accountNumber`, `iban`,
  `accountName`, `masterListStatus`, `lifecycleState`, `complianceScore` (if compliant).

#### Scenario: Compliance report detail displays aggregated metrics

- **GIVEN** a `ComplianceReport` for period "2026-Q1"
- **WHEN** an operator opens the detail page
- **THEN** the page MUST display summary stats (total accounts, compliant count,
  compliance percentage) and a table of per-rule pass/fail counts.

### REQ-SCHATKIST-010: Compliance seed data SHALL include three baseline banking rules

On first install, the app MUST load three seed `BankingRule` records via
`ConfigurationService::importFromApp()`:

1. **`rule-iban-format`** — validates Dutch IBAN format
   - `ruleType: "iban-format"`
   - `severity: "blocking"`
   - `evaluationCriteria: { pattern: "^NL[0-9]{2}[A-Z]{4}[0-9]{10}$" }`

2. **`rule-segregation`** — enforces IBAN uniqueness per administration
   - `ruleType: "segregation"`
   - `severity: "blocking"`
   - `evaluationCriteria: { checkDuplicates: true }`

3. **`rule-approval-required`** — requires treasurer/CFO approval for activation
   - `ruleType: "approval-required"`
   - `severity: "blocking"`
   - `evaluationCriteria: { requiresTreasurerApproval: true }`

Seed rules are idempotent — re-importing MUST NOT create duplicates.

#### Scenario: Seed rules load on first install
@e2e exclude partly covered by tests/Unit/Settings/BankingRuleSeedsTest.php (phpunit: the fragment seeds the three rules, each with a unique slug equal to its rule number, so a re-import matches them). Not asserted: `importFromApp` itself creating the records and skipping duplicates, which needs OpenRegister.

- **GIVEN** a fresh shillinq installation
- **WHEN** `ConfigurationService::importFromApp("shillinq", register_data, force: false)` is called
- **THEN** three `BankingRule` records MUST exist with `{ ruleNumber: "rule-iban-format", ... }`,
  `{ ruleNumber: "rule-segregation", ... }`, `{ ruleNumber: "rule-approval-required", ... }`;
  **AND** re-importing with `force: false` MUST NOT create duplicates.

## Daily treasury position (synced from archived add-shillinq-bookkeeping-operations)

These requirements were ADDED by the archived change `2026-06-14-add-shillinq-bookkeeping-operations`
but never reached this main spec. They are written here as the code has them
(`lib/Settings/register.d/add-shillinq-bookkeeping-operations.json`, `src/manifest.json`,
`lib/Service/TreasuryPositionSeries.php`), not as the archived text proposed. Not built, and so
left out: a daily scheduled workflow that creates the position record (archived REQ-SBK-007) and a
municipality-size setting per administration (archived REQ-SBK-006).

### Requirement: REQ-SBK-001 — Schatkistbankieren compliance

Treasury banking SHALL be followed through a daily position per administration, not a parallel
ledger: deposits and withdrawals on a treasury account post to the general ledger as ordinary bank
transactions, and the position is read from those postings.

#### Scenario: A treasury deposit posts to the general ledger

- **GIVEN** a gemeente administration with account 1100 flagged as a treasury account
- **WHEN** a deposit with the State Treasury is booked
- **THEN** it SHALL be an ordinary `GLTransaction` with `GLLine` rows on account 1100
- **AND** no separate schatkist ledger record SHALL be written.

### Requirement: REQ-SBK-002 — Account schatkist flagging

The `Account` schema SHALL carry a boolean `isTreasuryAccount` (title "Is Schatkist Account",
default `false`), added to the T1 Account schema by deep-merge. Only postings on accounts with
`isTreasuryAccount: true` count toward the daily position.

#### Scenario: An unflagged account stays out of the position
@e2e exclude covered by tests/Unit/Scenario/SchatkistPositionScenariosTest.php::testOnlyTreasuryFlaggedAccountsCountTowardThePosition (phpunit; the Account flag defaults to false and the aggregation filters on it; the engine's summing is not run here)

- **GIVEN** account 1100 with `isTreasuryAccount: true` and account 1110 without the flag
- **WHEN** both receive a posting on the same business day
- **THEN** only the posting on 1100 SHALL count toward that day's `SchatkistPosition.position`.

### Requirement: REQ-SBK-003 — SchatkistPosition register

The `SchatkistPosition` schema (title "Schatkist-positie") SHALL hold one daily position per
administration with `administrationId` and `businessDate` (date) required, and `position` (number,
derived), `currency` (default `EUR`), `thresholdAmountApplies` (boolean, default `false`),
`thresholdAmountAmount` (number, nullable: the drempelbedrag) and `aboveThreshold` (boolean,
default `false`). Read access SHALL be limited to the treasury officer, bookkeeper and auditor
groups.

#### Scenario: A position without a business date is refused
@e2e exclude covered by tests/Unit/Scenario/RequiredFieldRefusalScenariosTest.php::testATreasuryPositionWithoutABusinessDateIsRefused (phpunit)

- **GIVEN** a treasury officer
- **WHEN** they save a `SchatkistPosition` without `businessDate`
- **THEN** the save SHALL be refused as invalid.

### Requirement: REQ-SBK-004 — Daily position aggregation

`SchatkistPosition.position` SHALL be declared as an `x-openregister-aggregations` entry over
`GLLine`, filtered on `isTreasuryAccount: true` and `postingDate` equal to the record's
`businessDate`, summing `amount` per side into `debit` and `credit`. No PHP service computes the
position.

#### Scenario: The day's postings make the position
@e2e exclude covered by tests/Unit/Scenario/SchatkistPositionScenariosTest.php::testThePositionSumsDebitAndCreditOfThatBusinessDayOnly (phpunit; the aggregation sums debit and credit of GLLine on the record's business date; the engine's arithmetic is not run here)

- **GIVEN** treasury-account postings on 2026-06-03 of 100,000 debit and 40,000 credit
- **WHEN** the `SchatkistPosition` for 2026-06-03 is read
- **THEN** its aggregation SHALL report debit 100,000 and credit 40,000 for that day only.

### Requirement: REQ-SBK-005 — Drempelbedrag seed

The app SHALL ship `lib/Settings/seeds/schatkist-thresholds.json` with the drempelbedrag as a
percentage of the begrotingstotaal per municipality size: `small_municipality` 0.75 (begroting
up to €500 mln) and `large_municipality` 0.5 (above €500 mln), each citing Wet HOF art. 2 and the
Regeling schatkistbankieren decentrale overheden.

#### Scenario: The seed names both sizes

- **GIVEN** the shipped seed
- **WHEN** it is read
- **THEN** it SHALL list `small_municipality` at 0.75 and `large_municipality` at 0.5 percent of
  the begroting, with their legal citation.

@e2e exclude covered by tests/Unit/Scenario/SeedFileScenariosTest.php::testTreasurySeedNamesBothMunicipalitySizesWithTheirCitation (phpunit)

### Requirement: REQ-SBK-008 — Threshold-crossing notification

`SchatkistPosition` SHALL declare an `x-openregister-notifications` entry `onAboveThreshold` that
fires when a position is updated with `aboveThreshold: true`, sends a Nextcloud notification to the
`treasury-officer` group and to users with manage rights on the record, with the subject
"Treasury banking threshold exceeded: position {position} EUR on {businessDate}" (Dutch:
"Schatkist-drempel overschreden: ...").

#### Scenario: A position above the drempelbedrag alerts the treasurer
@e2e exclude covered by tests/Unit/Scenario/SchatkistPositionScenariosTest.php::testAPositionAboveTheThresholdNotifiesTheTreasuryOfficersWithTheDate (phpunit; the notification is declared on update with aboveThreshold true, to the treasury-officer group, naming position and date; delivery is OpenRegister's)

- **GIVEN** a treasury officer in the `treasury-officer` group
- **WHEN** the position of 2026-06-03 is saved with `aboveThreshold: true`
- **THEN** they SHALL receive a notification naming the position and the business date.

### Requirement: REQ-SBK-009 — Manifest entries

`src/manifest.json` SHALL declare the dashboard page `SchatkistPositie` ("Treasury position", route
`/overheid/schatkist-positie`) on `SchatkistPosition`, visible only for administrations whose
`administrationType` is `municipality`.

#### Scenario: Only a gemeente sees the treasury position
@e2e exclude covered by tests/Unit/Scenario/SchatkistPositionScenariosTest.php::testTheTreasuryPositionPageIsOfferedToMunicipalitiesOnly (phpunit; the page and its one menu entry are visible for administrationType municipality only)

- **GIVEN** one municipality and one zzp administration
- **WHEN** a user opens the app in each
- **THEN** the Treasury position page SHALL be offered for the municipality only.

### Requirement: REQ-SBK-010 — Liquidity reporting

The Treasury position dashboard SHALL show: a line chart of the daily position over the last 90
days with the drempelbedrag as a reference line (served by
`/apps/shillinq/api/v1/public-sector/treasury-position`, which only reads and orders the stored
positions), a count of days above the threshold in the last 90 days, and a table of the ten most
recent daily positions, newest first.

#### Scenario: The dashboard shows the last 90 days
@e2e exclude partly covered by tests/Unit/Service/TreasuryPositionSeriesTest.php::testOrdersTheWindowAndCarriesTheThreshold (phpunit: the series holds the days in the window, oldest first, with the threshold and the days above it). Not asserted: the chart drawn on the page.

- **GIVEN** daily positions for the last 120 days, 3 of the last 90 above the threshold
- **WHEN** the Treasury position page opens
- **THEN** the chart SHALL draw the last 90 days with the threshold line
- **AND** the days-above-threshold block SHALL read 3
- **AND** the table SHALL list the ten newest positions.

### Requirement: REQ-SBK-011 — No parallel ledger

Treasury accounts MUST post to the general ledger like any other bank account. There SHALL be no
separate schatkist ledger and no separate reconciliation: `SchatkistPosition` holds positions read
from the ledger, never postings.

#### Scenario: Removing a position leaves the ledger intact

- **GIVEN** a `SchatkistPosition` for a business day
- **WHEN** it is deleted
- **THEN** the `GLLine` postings of that day SHALL be unchanged.

### Requirement: A banking rule without a check fails closed (REQ-SCHATKIST-011)

An active `BankingRule` (REQ-SCHATKIST-003) whose `ruleType` the validator has no check for (`transaction-limit`, `reporting-period`) SHALL fail when a `TreasuryAccount` in its administration is evaluated for activation. The log SHALL name the rule and say its rule type has no check yet. A failed rule of `severity` `blocking` SHALL block activation; a failed rule of any other severity SHALL be logged and SHALL NOT block it.

#### Scenario: A rule type without a check fails closed
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testABlockingRuleTypeWithoutACheckBlocksActivation and ::testARuleTypeWithoutACheckFailsClosedAndIsLogged (phpunit).

- **GIVEN** an active blocking `BankingRule` with `ruleType` `transaction-limit` or `reporting-period`
- **WHEN** a `TreasuryAccount` in its administration is evaluated for activation
- **THEN** the rule SHALL fail, activation SHALL be blocked, and the log SHALL name the rule and say its rule type has no check yet.

#### Scenario: A non-blocking rule of such a type does not block
@e2e exclude covered by tests/Unit/Lifecycle/ComplianceValidatorTest.php::testAWarningRuleTypeWithoutACheckDoesNotBlock (phpunit).

- **GIVEN** the same rule with `severity` `warning`
- **WHEN** the account is evaluated
- **THEN** the rule SHALL be logged as failed, and activation SHALL NOT be blocked by it.
