---
status: done
---

# Spec: bookkeeping-financial-statements

**Status:** proposed
**Scope:** shillinq
**Tier:** T2 (compliance + operations)
**Depends on:** `../bookkeeping-chart-of-accounts/spec.md` (T1 accounts),
`../bookkeeping-general-ledger/spec.md` (T1 GL transactions)

## Purpose

This specification defines the requirements for bookkeeping financial statements in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### REQ-FS-001: Financial statements SHALL be declared as `BalanceSheet` + `TrialBalance` + `ConsolidatedReport` + `ConsolidationGroup` registers, not computed tables

Financial statements MUST be expressed as four new registers in
`lib/Settings/shillinq_register.json` per ADR-024:

- `BalanceSheet` — statement of assets, liabilities, and equity at a fiscal-period snapshot (status: draft/final/published).
- `TrialBalance` — listing of all GL accounts with debit/credit balances for period verification (isBalanced flag).
- `ConsolidatedReport` — aggregation of financials across multiple administrations with consolidation method and inter-company elimination tracking.
- `ConsolidationGroup` — definition of organizations consolidated together with elimination rules and consolidation method (full/proportional/equity).

This capability **enables comprehensive audit-ready financial reporting**
for Dutch public-sector and SMB compliance. Posting GL entries materialises
the underlying data for balance-sheet and trial-balance aggregation. The
registers themselves are lifecycle-managed (draft → final → published) per
REQ-FS-003. Balance-sheet line composition and trial-balance verification
are pure aggregations per REQ-FS-004 and REQ-FS-005.

UBL 2.1 / Peppol BIS 3.0 outbound financial-statement e-transmission is
**explicitly deferred to T4**; this T2 capability ships internal financial
reporting + consolidation. The `BalanceSheet` schema declares fields that
T4's e-transmission capability will populate via additional calculations.

#### Scenario: Reviewer confirms no parallel financial-report tables
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming
  `balance_sheet`, `trial_balance`, `consolidated_*`, or
  `financial_statement_*`
- **THEN** no such classes SHALL exist.

#### Scenario: GL posting materialises balance-sheet data
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** T2 is live and GL entries are posted for FY 2026
- **WHEN** a balance sheet is drafted for FY 2026
- **THEN** the balance-sheet aggregation MUST compute totals from GL entries
  grouped by Account.accountType, **AND** the `BalanceSheet` register entry
  MUST reference the FiscalYear and have `status: draft`.

### REQ-FS-002: The `BalanceSheet` schema SHALL declare a fixed minimum field set

The system SHALL satisfy this requirement: The `BalanceSheet` schema SHALL declare a fixed minimum field set.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `reportDate` | datetime | Yes | Snapshot date of the balance sheet (typically fiscal-year-end) |
| `totalAssets` | number | No | Computed total assets in base currency |
| `totalLiabilities` | number | No | Computed total liabilities in base currency |
| `totalEquity` | number | No | Computed total equity in base currency |
| `currency` | string (ISO 4217) | Yes | Base currency (EUR) |
| `status` | enum | Yes | One of `draft`, `final`, `published` (per REQ-FS-003) |
| `fiscalYearId` | string | Yes | FK to `FiscalYear` |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:Table`.

#### Scenario: Schema validator accepts minimal balance sheet
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the schema
- **WHEN** `{reportDate:"2026-12-31", currency:"EUR", status:"draft", fiscalYearId:"fy-2026", administrationId:"adm-1"}` is saved
- **THEN** validation MUST pass.

#### Scenario: Balance-sheet totals are computed, not manual entry
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** GL entries totalling €150k assets, €50k liabilities, €100k equity
- **WHEN** balance-sheet aggregation is run
- **THEN** the computed totals MUST equal the GL summary; manual field entry
  MUST be rejected or marked as override with audit trail.

### REQ-FS-003: `BalanceSheet` + `TrialBalance` + `ConsolidatedReport` SHALL declare a lifecycle draft → final → published

These three registers MUST declare an `x-openregister-lifecycle` block with:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `final` | operator or scheduled action on fiscal-period close | FiscalPeriod is closed per REQ-FC-001; GL entries posted; aggregations verified |
| `final` | `published` | operator action (role `controller`) | publication workflow per OR publication-extension (ADR-022) or fallback per ADR-031 |
| `published` | `archived` | operator action after retention period | per administration retention policy |

The `draft → final` transition fires via OR's `ScheduledWorkflow` primitive
(per ADR-031 §"Background jobs that walk an object queue" path 2) or operator
action on fiscal-year close.

#### Scenario: Closing fiscal period transitions draft statements to final
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a `draft` BalanceSheet for FY 2026 with GL entries posted
- **WHEN** the operator closes FiscalYear 2026 or scheduled workflow ticks
- **THEN** the BalanceSheet state MUST transition to `final`; **AND**
  `aggregations` (REQ-FS-004) MUST be verified and populated;
  **AND** the TrialBalance MUST also transition to `final`.

#### Scenario: Published balance sheet is immutable
@e2e exclude spec drift, not covered by a test: the shipped `BalanceSheet` schema has only the statuses `draft` and `final`, so there is no `published` state to make immutable and no "immutable published statement" refusal. The `published` state with its lock exists on `TrialBalance` only, where it is a lifecycle description

- **GIVEN** a `published` BalanceSheet
- **WHEN** an operator attempts to modify any field
- **THEN** the save MUST fail with "immutable published statement" error
  (except audit-related metadata).

### REQ-FS-004: Balance-sheet composition SHALL be a declarative aggregation grouping GL entries by account type

The system SHALL satisfy this requirement: Balance-sheet composition SHALL be a declarative aggregation grouping GL entries by account type.

When a `BalanceSheet` transitions from `draft` to `final`, the aggregation
MUST compute:

```
SELECT Account.accountType, SUM(debit - credit) as balance
FROM GeneralLedgerEntry
WHERE FiscalYear.id = this.fiscalYearId AND entryDate BETWEEN FiscalYear.startDate AND FiscalYear.endDate
GROUP BY Account.accountType
```

Buckets:
- Assets (Account.accountType = "assets") → totalAssets
- Liabilities (Account.accountType = "liabilities") → totalLiabilities
- Equity (Account.accountType = "equity") → totalEquity

The aggregation MUST be `x-openregister-aggregations` per ADR-031; no
`BalanceSheetService.php`.

#### Scenario: Assets = Liabilities + Equity validates balance-sheet equation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** GL entries with €200k assets, €80k liabilities, €120k equity
- **WHEN** balance-sheet aggregation runs
- **THEN** the computed totals MUST satisfy Assets = Liabilities + Equity;
  **AND** if not, an `isBalanced: false` flag MUST surface with diagnostic detail.

### REQ-FS-005: Trial balance SHALL be a declarative aggregation listing GL accounts with debit/credit balances and verification check

The `TrialBalance` register MUST declare an aggregation:

```
SELECT Account.accountNumber, Account.name, Account.accountType,
       SUM(CASE WHEN debit > 0 THEN debit ELSE 0 END) as totalDebits,
       SUM(CASE WHEN credit > 0 THEN credit ELSE 0 END) as totalCredits
FROM GeneralLedgerEntry
WHERE FiscalYear.id = this.fiscalYearId AND entryDate BETWEEN FiscalYear.startDate AND FiscalYear.endDate
GROUP BY Account.accountNumber, Account.name, Account.accountType
```

The `TrialBalance` schema MUST include:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `reportDate` | datetime | Yes | Snapshot date (typically fiscal-year-end) |
| `totalDebits` | number | No | Sum of all debit balances |
| `totalCredits` | number | No | Sum of all credit balances |
| `isBalanced` | boolean | No | Computed flag: totalDebits = totalCredits |
| `status` | enum | Yes | One of `draft`, `verified`, `final` (per REQ-FS-003) |
| `preparedBy` | string | No | Actor who prepared or verified (audit trail) |
| `fiscalYearId` | string | Yes | FK to FiscalYear |
| `administrationId` | string | Yes | FK to administration |

The aggregation MUST be `x-openregister-aggregations` per ADR-031; no
`TrialBalanceService.php`.

#### Scenario: Trial balance verifies debits = credits
@e2e exclude proven in part by tests/Unit/Scenario/TrialBalanceVerificationScenariosTest.php::testTheTrialBalanceSumsDebitsAndCreditsAndChecksTheyAreEqual (phpunit): the `trialBalanceTotals` aggregation sums the debit and credit lines of the ledger without eliminated lines and checks them into `isBalanced`. Not asserted: the engine's arithmetic, the per-account listing (declared inert until openregister#432) and the footer text "Trial Balance Verified"

- **GIVEN** GL entries totalling €500k debits and €500k credits
- **WHEN** trial-balance aggregation runs
- **THEN** `isBalanced` MUST be `true`; **AND** the report MUST list all accounts
  with their balances; **AND** the footer MUST confirm "Trial Balance Verified".

#### Scenario: Trial balance flags imbalance with diagnostic
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** GL entries totalling €500k debits but €495k credits (€5k error)
- **WHEN** trial-balance aggregation runs
- **THEN** `isBalanced` MUST be `false`; **AND** a diagnostic message MUST
  list accounts with potential errors, highlighting the €5k discrepancy.

### REQ-FS-006: Consolidation SHALL declare `ConsolidationGroup` with elimination rules; `ConsolidatedReport` aggregates across organizations with inter-company elimination

The `ConsolidationGroup` schema MUST declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `name` | string | Yes | Name of the consolidation group |
| `consolidationMethod` | enum | Yes | One of `full`, `proportional`, `equity` per IFRS 10/11/12 |
| `status` | enum | Yes | One of `active`, `inactive`, `archived` |
| `parentOrganizationId` | string | No | FK to parent organization (if applicable) |
| `eliminationRules` | object | No | Consolidation elimination rules (offset-by-FK, percentage-based, custom) |
| `administrationIds` | array of string | Yes | FKs to Administration records being consolidated |

The `ConsolidatedReport` schema MUST declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `reportNumber` | string | Yes | Unique identifier |
| `reportDate` | datetime | Yes | Consolidation snapshot date |
| `consolidationGroupId` | string | Yes | FK to ConsolidationGroup |
| `consolidationMethod` | enum | Yes | Method used (full/proportional/equity) |
| `eliminationsApplied` | boolean | No | Whether inter-company eliminations have been posted |
| `status` | enum | Yes | One of `draft`, `final`, `published` (per REQ-FS-003) |
| `fiscalYearId` | string | Yes | FK to FiscalYear |

Consolidation workflow (inter-company elimination, reclassification) MUST
consume OR's consolidation extension per ADR-022 via `x-openregister-lifecycle`
or per ADR-031 exception via single-method `OCA\Shillinq\Consolidation\ConsolidationGuard`.

#### Scenario: Consolidation group defines elimination rules
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a ConsolidationGroup with parent organization Acme BV and
  subsidiary Acme Services BV (70% ownership)
- **WHEN** consolidation rules are configured for full consolidation with
  elimination of inter-company sales
- **THEN** the `eliminationRules` object MUST capture the rule set;
  **AND** the `consolidationMethod: full` MUST be set.

#### Scenario: Consolidated report applies elimination rules
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** Acme BV with €1M revenue and Acme Services BV with €300k revenue,
  of which €100k is inter-company
- **WHEN** consolidated-report aggregation runs with elimination rules
- **THEN** the consolidated revenue MUST be €1.2M (€1M + €300k - €100k elimination);
  **AND** `eliminationsApplied: true` MUST be set; **AND** audit trail MUST
  record the elimination amounts.

### REQ-FS-007: Financial-statement publication workflow SHALL consume OR's publication extension; no shillinq publisher service

The system SHALL satisfy this requirement: Financial-statement publication workflow SHALL consume OR's publication extension; no shillinq publisher service.

When a `BalanceSheet`, `TrialBalance`, or `ConsolidatedReport` transitions from
`final` to `published`, the publication workflow runs via OR's publication
extension (per ADR-022) or per ADR-031 exception via single-method `ConsolidationGuard`.

Publication MUST:
- Emit the statement in configured formats (PDF, Excel, XML per REQ-FS-002)
- Notify stakeholders per OR's notification engine
- Record publication timestamp and actor for audit trail
- Mark statement immutable (no further changes allowed)

No PHP publisher service in shillinq; symmetric to AP/AR pattern.

#### Scenario: Reviewer confirms no parallel publisher service
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/Publisher*.php`,
  `lib/Service/Publish*.php`, `lib/Service/Report*.php`
- **THEN** no such files SHALL exist (other than the conditional
  `ConsolidationGuard` lifecycle guard, single method, explicitly cited
  as ADR-031 exception).

#### Scenario: Published statement triggers stakeholder notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a `final` BalanceSheet
- **WHEN** an operator transitions it to `published`
- **THEN** the publication workflow MUST fire; **AND** OR's notification engine
  MUST dispatch the statement to configured stakeholders (auditor, board,
  tax authority per administration policy); **AND** the statement MUST be
  immutable thereafter.

### REQ-FS-008: Manifest navigation SHALL declare 4 entries: Balance Sheet, Trial Balance, Consolidations, Consolidated Report

The system SHALL satisfy this requirement: Manifest navigation SHALL declare 4 entries: Balance Sheet, Trial Balance, Consolidations, Consolidated Report.

Add to `src/manifest.json` four navigation menu entries with their corresponding
`type: index` and `type: detail` pages:

- `Balance Sheet` → `CnIndexPage(BalanceSheet)` + `CnDetailPage(BalanceSheet)`
- `Trial Balance` → `CnIndexPage(TrialBalance)` + `CnDetailPage(TrialBalance)`
- `Consolidations` → `CnIndexPage(ConsolidationGroup)` + `CnDetailPage(ConsolidationGroup)`
- `Consolidated Report` → `CnIndexPage(ConsolidatedReport)` + `CnDetailPage(ConsolidatedReport)`

Per ADR-022, all pages MUST use shared OpenRegister components (CnIndexPage,
CnDetailPage) and schema-driven forms. No custom pages.

#### Scenario: Manifest validation passes with 4 new entries
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the updated manifest
- **WHEN** `node tests/validate-manifest.js` runs
- **THEN** the validation MUST exit 0; all entries must reference valid
  registers and pages.

### Requirement: Balance accounts carry a cash flow category (REQ-RCF-001)

Every balance sheet account SHALL be classifiable as cash, working capital,
fixed assets, financing or equity, and the app SHALL list the balance
accounts that have no category yet.

#### Scenario: A bookkeeper finds an unclassified account

- GIVEN account 1300 Debiteuren of type assets without a cash flow category
- WHEN the bookkeeper opens the cash flow account check
- THEN 1300 Debiteuren is listed with a link to set its category

### Requirement: The cash flow statement reconciles to the change in cash (REQ-RCF-002)

The cash flow statement for a period SHALL show the operating, investing
and financing cash flows by the indirect method, and their sum SHALL equal
the change in the balances of cash accounts over the period; any
difference SHALL be shown as a separate unclassified line naming its
accounts.

#### Scenario: A director reads September year to date

- GIVEN the seed administration with result EUR 48,000, depreciation EUR 6,000, debtors up EUR 10,000, creditors up EUR 4,000, investments EUR 12,000 and a loan repayment EUR 8,000
- WHEN the director opens the cash flow statement for 2026-01-01 to 2026-09-30
- THEN operating shows EUR 48,000, investing EUR -12,000 and financing EUR -8,000
- AND the change in cash shows EUR 28,000 with no unclassified line

#### Scenario: An unclassified account shows as a difference

- GIVEN a balance account with a movement of EUR 500 in the period and no cash flow category
- WHEN the statement is shown
- THEN a line "Niet ingedeeld" shows EUR 500 and names that account

### Requirement: Every cash flow figure opens its lines (REQ-RCF-003)

Each figure on the cash flow statement page SHALL link to the posted ledger
lines of its accounts within the period.

#### Scenario: A director checks the investments

- GIVEN the cash flow statement showing investing EUR -12,000
- WHEN the director clicks that figure
- THEN the ledger lines page lists the posted fixed asset lines of the period adding up to EUR 12,000

### Requirement: The annual accounts use the same cash flow (REQ-RCF-004)

The annual accounts document SHALL contain a kasstroomoverzicht section
taken from the same calculator as the page, and SHALL store it as a
`CashFlowStatement` record with method indirect.

#### Scenario: Generating the annual accounts

- GIVEN an administration with a closed fiscal year 2025
- WHEN the bookkeeper generates the annual accounts for 2025
- THEN the document contains a kasstroomoverzicht whose totals equal the cash flow page for 2025-01-01 to 2025-12-31
- AND a `CashFlowStatement` record with method indirect is stored for that report

### Requirement: Profit and loss compares periods (REQ-RFS-001)

The profit and loss page SHALL show the result per account for a chosen date
range and, on request, for the previous period and the same period last
year, each with the difference.

#### Scenario: A director compares September year to date

- GIVEN a director on the profit and loss page with range 2026-01-01 to 2026-09-30 and comparison same period last year
- WHEN the page loads
- THEN it shows revenue EUR 180,000 against EUR 150,000 and a difference of EUR 30,000
- AND the result EUR 48,000 against EUR 30,000

### Requirement: The balance sheet honours its date and includes the running result (REQ-RFS-002)

The balance sheet page SHALL show balances of posted lines up to the chosen
date, and SHALL show the current fiscal year's result to that date as an
equity line while the year is open, so that assets equal liabilities plus
equity.

#### Scenario: A balance sheet at the end of September

- GIVEN an open fiscal year 2026 with a result to 2026-09-30 of EUR 48,000
- WHEN the bookkeeper opens the balance sheet as of 2026-09-30
- THEN equity shows "Resultaat lopend boekjaar" EUR 48,000
- AND total assets equal total liabilities plus equity

#### Scenario: A posting after the date is left out

- GIVEN a transaction posted with posting date 2026-10-02
- WHEN the balance sheet as of 2026-09-30 is shown
- THEN that transaction's amounts are not in it

### Requirement: Every figure opens the lines behind it (REQ-RFS-003)

Each account figure on both statement pages and each trial balance line
SHALL link to a list of the posted ledger lines of that account within the
figure's date range, each of which opens its transaction.

#### Scenario: A bookkeeper checks the housing costs

- GIVEN the profit and loss page showing EUR 36,000 on 4100 Huisvesting for 2026-01-01 to 2026-09-30
- WHEN they click that figure
- THEN the ledger lines page lists the posted 4100 lines of that range adding up to EUR 36,000
- AND each line opens its general ledger transaction

### Requirement: Documents show the screen's figures (REQ-RFS-004)

The profit and loss and balance sheet document generators SHALL take their
figures from the same calculator as the pages.

#### Scenario: The PDF matches the page

- GIVEN the balance sheet page as of 2026-09-30
- WHEN the bookkeeper generates the balance sheet document for that date
- THEN every total in the document equals the page's
