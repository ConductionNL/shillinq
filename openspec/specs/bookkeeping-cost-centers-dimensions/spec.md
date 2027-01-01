---
status: done
---

# Spec: bookkeeping-cost-centers-dimensions

**Status:** proposed
**Scope:** shillinq
**Tier:** T4 (advanced engine)
**Depends on:** bookkeeping-general-ledger (T1)

## Purpose

This specification defines the requirements for bookkeeping cost centers dimensions in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.


## Requirements

### Requirement: REQ-CC-001: The system SHALL store analytical dimensions as OpenRegister-managed registers declared in the app manifest

The system SHALL satisfy this requirement: The system SHALL store analytical dimensions as OpenRegister-managed registers declared in the app manifest.

Cost centers, kostendragers (cost units), projects, and any custom
analytical dimension MUST be declared as registers in
`lib/Settings/shillinq_register.json` and surfaced through
`src/manifest.json` per ADR-024. The set of supported dimension
types MUST be open: an administration MAY add a custom dimension
register (e.g. "department", "product line", "campaign") by
declaring it the same way, without code changes to shillinq's
PHP layer (per ADR-022 — consume OR's register abstraction rather
than write a parallel dimension table).

#### Scenario: Reviewer confirms no parallel dimension table
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming
  `cost_center` / `dimension` / `cost_unit`
- **THEN** no such classes SHALL exist; all dimensions are
  OR-managed registers.

#### Scenario: A custom dimension register is consumable through the same path as the built-in ones

- **GIVEN** an operator-defined `Campaign` register declared in
  `lib/Settings/shillinq_register.json` with
  `x-openregister-purpose: dimension`
- **WHEN** the manifest declares an index/detail page for it
- **THEN** the dimension MUST be selectable from the GL line entry
  form alongside the built-in cost-center and kostendrager
  dimensions, with no shillinq PHP edits.

### Requirement: REQ-CC-002: The `CostCenter` schema SHALL declare a fixed minimum field set with hierarchy

The system SHALL satisfy this requirement: The `CostCenter` schema SHALL declare a fixed minimum field set with hierarchy.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `code` | string | Yes | Operator-assigned unique reference within the administration |
| `name` | string | Yes | Human-readable name |
| `parentCode` | string | No | FK to parent `CostCenter.code` for hierarchy via `x-openregister-relations` self-relation |
| `responsibleUser` | string | No | NC user id of the cost-center owner |
| `lifecycleState` | enum | Yes | One of `active`, `blocked`, `archived` (mirrors `Account` lifecycle per REQ-CoA-005) |
| `administrationId` | string | Yes | FK to the administration |

Equivalent schemas MUST be declared for `KostenDrager` (cost unit /
cost object) and `Project`. The three share the same shape; the
distinction is semantic (per Dutch GAAP and accounting practice)
and surfaces in the UI labels.

#### Scenario: A cost-center hierarchy resolves via OR's relation engine
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** cost-center `KC-100 Sales` and child `KC-110 Sales NL`
- **WHEN** the child's `parentCode` is set to `KC-100`
- **THEN** OR's relation engine MUST resolve the parent on read;
  **AND** the segment P&L (per REQ-CC-005) MUST roll child amounts
  up to the parent.

### Requirement: REQ-CC-003: The `GLLine` schema SHALL carry optional dimension references additively

The T1 `GLLine` schema MUST be extended additively with the
following optional fields (the T1 `costCenter` field is the
backwards-compatible alias for `costCenterCode`):

| Field | Type | Required | Purpose |
|---|---|---|---|
| `costCenterCode` | string | No | FK to `CostCenter.code` |
| `kostenDragerCode` | string | No | FK to `KostenDrager.code` |
| `projectCode` | string | No | FK to `Project.code` |
| `dimensions` | object | No | Free-form key→value map for custom dimensions, where each key matches a registered custom dimension register and the value matches that register's `code` field |

The `dimensions` map MUST be validated per registered custom
dimension (each key MUST point at an existing custom dimension
register, each value MUST resolve to an existing record in that
register). Validation is declared via OR's relation engine, not
written in PHP.

#### Scenario: A line referencing a non-existent custom dimension key fails validation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** no `Campaign` register is registered
- **WHEN** a `GLLine` is saved with `dimensions: {"campaign": "SUMMER2026"}`
- **THEN** the save MUST fail with an "unknown dimension key" error.

#### Scenario: A line referencing a missing dimension value fails validation
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the `Campaign` register is registered but contains no
  record with `code: "SUMMER2026"`
- **WHEN** a `GLLine` is saved with `dimensions: {"campaign": "SUMMER2026"}`
- **THEN** the save MUST fail with an "unknown dimension value" error.

### Requirement: REQ-CC-004: Cost allocation rules SHALL be declared as schema metadata per ADR-031, not authored as service classes

The system SHALL satisfy this requirement: Cost allocation rules SHALL be declared as schema metadata per ADR-031, not authored as service classes.

A cost-allocation rule (e.g. "spread overhead 1000-1099 across
KC-100/KC-200/KC-300 by 50/30/20") MUST be declared as an
`AllocationRule` register record. The schema MUST capture:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `name` | string | Yes | Operator-readable rule name |
| `sourceAccountPattern` | string | Yes | Glob or range pattern that matches source accounts (e.g. `1000-1099`) |
| `driver` | enum | Yes | One of `fixed-percentage`, `fixed-amount`, `volume`, `headcount` |
| `targets[]` | array of `{code, percentage?, amount?, source?}` | Yes | At least 2 entries; percentages MUST sum to 100 when `driver = fixed-percentage` |
| `targetDimension` | enum | Yes | One of `cost-center`, `kosten-drager`, `project` — identifies which dimension the `targets[].code` refers to |
| `cadence` | enum | Yes | One of `per-posting`, `monthly`, `period-close` |
| `lifecycleState` | enum | Yes | `active` / `paused` / `archived` |
| `administrationId` | string | Yes | FK to the administration |

When `cadence = per-posting`, the rule is evaluated by an
`x-openregister-lifecycle` action on `GLTransaction.post` that
creates additional balanced `GLLine` rows distributing the source
amount per the rule. When `cadence = monthly` or `period-close`,
an OR `ScheduledWorkflow` evaluates the rule on its cadence (per
ADR-031). No PHP `AllocationService.allocate()` ever runs the rule.

#### Scenario: Reviewer confirms no allocation service
@e2e exclude a static register/schema or code-shape rule with no runtime behaviour in the page

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Service/` classes with method names
  matching `allocate*` / `distributeCost*` / `spread*`
- **THEN** no such classes SHALL exist; allocation MUST be schema-
  declared.

#### Scenario: A fixed-percentage rule fails validation when targets do not sum to 100
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the `AllocationRule` schema
- **WHEN** a rule is saved with `driver: fixed-percentage` and
  `targets: [{code: "KC-100", percentage: 60}, {code: "KC-200", percentage: 30}]`
- **THEN** the save MUST fail with a "percentages must sum to 100"
  error.

#### Scenario: A per-posting rule splits a line on post
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an active `AllocationRule` matching source account
  `4900` with `driver: fixed-percentage`, targets
  `[{code: KC-100, percentage: 50}, {code: KC-200, percentage: 50}]`,
  `cadence: per-posting`
- **WHEN** a `GLTransaction` is posted with a single line `Dr 4900 €1000`
- **THEN** the lifecycle action MUST emit two additional
  cost-center-tagged lines splitting €500/€500, keeping the
  transaction balanced.

### Requirement: REQ-CC-005: The system SHALL expose a segment P&L derived from dimension-tagged GL lines via `x-openregister-aggregations`

The system SHALL satisfy this requirement: The system SHALL expose a segment P&L derived from dimension-tagged GL lines via `x-openregister-aggregations`.

Per ADR-031, segment P&L (P&L broken down by cost-center / project
/ custom dimension) MUST be declared as an
`x-openregister-aggregations` on `GLLine` keyed by
(`fiscalYearId`, `accountNumber`, dimension code). The aggregation
MUST be consumable by:

- launchpad dashboard widgets (per ADR-022 — launchpad reads aggregations
  via runtime GraphQL)
- the SBR/XBRL builder (per `bookkeeping-sbr-xbrl-reporting`) when
  segment reporting is required
- the manifest detail page on a CostCenter record (which renders
  that segment's roll-up)

No PHP `SegmentReportService.getByDimension()` aggregates from
ledger lines — the aggregation is declarative.

#### Scenario: Aggregation rolls dimension amounts up to a parent
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** posted lines tagged `KC-110 Sales NL` and `KC-120 Sales BE`
  (both children of `KC-100 Sales`)
- **WHEN** the segment P&L aggregation is queried for `KC-100`
- **THEN** the result MUST include the sum of both children's
  amounts under `KC-100`.

### Requirement: REQ-CC-006: Cost centers and other dimensions SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare navigation entries (under
`Bookkeeping > Dimensions`) with `type: index` + `type: detail`
pages for `CostCenter`, `KostenDrager`, `Project`, and any
operator-registered custom dimension register. The
`AllocationRule` register MUST also surface as an index/detail
page. All pages MUST be rendered by the generic
`@conduction/nextcloud-vue` `CnIndexPage` / `CnDetailPage`
components — no bespoke Vue files (per ADR-024 Tier-4).

#### Scenario: A newly registered custom dimension appears in the nav after manifest reload
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the operator adds a `Campaign` dimension register and
  a corresponding manifest entry
- **WHEN** the manifest is reloaded
- **THEN** the `Bookkeeping > Dimensions > Campaign` entry MUST
  appear with no PHP / Vue edits.

### Requirement: REQ-CC-007: This capability SHALL pre-position `time-per-cost-center` as the data shape WBSO (T4-specialized) will consume

The fields and aggregations declared here MUST be sufficient for a
later T4-specialized WBSO capability to derive `hours-per-project`
totals without modification — i.e. the `Project` register's `code`
field, the `GLLine.projectCode` FK, and the segment P&L
aggregation MUST shape such that a WBSO time-tracking capability
can join time records to projects and aggregate hours per project
per fiscal year. This requirement names a downstream dependency;
it does not require any WBSO code in this capability.

#### Scenario: A WBSO-style projection query works without changes
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a hypothetical `TimeEntry` register tagged by
  `projectCode`
- **WHEN** an aggregation joins `TimeEntry.hours` to
  `Project.code` and groups by `Project.code` and
  `Project.fiscalYearId`
- **THEN** the join MUST resolve cleanly using the dimension shape
  declared here, with no schema changes required.

### Requirement: An administration keeps posting restrictions (REQ-LBR-004)

Shillinq SHALL provide a `PostingRestriction` schema per administration with
`accountPattern`, `costCenterCode`, `projectCode`, `reason`, `validFrom`,
`validTo` and a lifecycle, and a settings page to list, add and retire
restrictions.


#### Scenario: A controller adds a restriction

- GIVEN a controller on the posting restrictions settings page of Gemeente Voorbeeld
- WHEN they add account pattern 4600, cost centre KP-100, project P-2026-014 with a reason and save
- THEN the restriction is listed as active with its reason

### Requirement: A blocked combination cannot be posted (REQ-LBR-005)

When a journal entry or a general ledger transaction made by a person is
posted, the post guard MUST refuse it if a line's account starts with an
active restriction's `accountPattern` and the line's cost centre and project
match the restriction's (an empty value on the restriction matches any),
on the posting date. The refusal SHALL name the restriction's reason.


#### Scenario: A bookkeeper books a sports subsidy on the wrong cost centre
@e2e exclude covered by tests/Unit/Lifecycle/PostingRestrictionGuardTest.php::testTheSportsSubsidyOnTheWrongCostCentreIsRefusedWithTheFullMessage (phpunit); the guard refuses the post server-side, no screen of its own

- GIVEN the active restriction for 4600, KP-100 and P-2026-014
- WHEN a bookkeeper posts a journal entry with a line on 4600 for cost centre KP-100 and project P-2026-014
- THEN the post is refused with the reason "Sportakkoord-subsidies lopen via Sociaal Domein, niet via bestuursondersteuning"

#### Scenario: The same line on the allowed cost centre posts
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN the same restriction
- WHEN the line is on cost centre KP-300 Sociaal Domein
- THEN the entry posts

### Requirement: A ledger line carries a signed amount (REQ-RSR-001)

`GLLine` SHALL declare `signedAmount`, equal to `amount` for a credit line and
to minus `amount` for a debit line.

#### Scenario: A cost line is negative
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job


- GIVEN a posted debit line of EUR 3,000 on 4100 Huisvesting
- WHEN its signed amount is read
- THEN it is minus EUR 3,000

### Requirement: Only posted profit and loss lines count in a segment result (REQ-RSR-002)

When a transaction posts, each of its lines SHALL be stamped with its
account class and as counting in results. When a transaction is reversed,
its lines and the lines of the transaction it reverses SHALL stop counting.
Segment aggregations MUST include only lines of class `pnl` that count.

#### Scenario: A bank line and a draft are left out
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job


- GIVEN posted lines for KP-300 of EUR 40,000 credit on 8200, EUR 25,000 debit on 4000, EUR 3,000 debit on 4100 and EUR 40,000 debit on bank account 1100, and a draft line of EUR 5,000 debit on 4000
- WHEN the segment result for KP-300 in September 2026 is read
- THEN it is EUR 12,000

### Requirement: The segment dashboard shows revenue, costs and result (REQ-RSR-003)

The segment dashboard SHALL show, per segment of the chosen type (cost
centre, cost object, project, analytical dimension) and for the chosen
period, the revenue, the costs and the result.

#### Scenario: A manager reads Sociaal Domein's September

- @e2e tests/e2e/reporting-segment-results.spec.ts

- GIVEN a manager on the segment P&L dashboard with segment type cost centre and period September 2026
- WHEN the table loads
- THEN the row for KP-300 Sociaal Domein shows revenue EUR 40,000, costs EUR 28,000 and result EUR 12,000

### Requirement: REQ-ADIM-001 — The system SHALL provide ONE canonical analytical-dimension register discriminated by a `dimensionType` enum

Cost centers, cost objects, custom dimensions and projects MUST all be
`AnalyticalDimension` objects (register fragment
`bookkeeping-cost-centers-dimensions.json`), told apart by `dimensionType`:
`cost-center`, `cost-object`, `custom` or `project`. `CostCenter` and
`KostenDrager` are no longer declared. `code` MUST be unique per
`(administrationId, dimensionType)`.

#### Scenario: A cost object is a dimension
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testACostObjectIsSavedAsAnAnalyticalDimensionOfTypeCostObject (phpunit; the schema accepts dimensionType cost-object and refuses other values; the save itself is OpenRegister's)

- GIVEN a bookkeeper who adds kostendrager "Product A"
- WHEN it is saved
- THEN it is an `AnalyticalDimension` with `dimensionType: cost-object`

### Requirement: REQ-ADIM-002 — The unified register SHALL preserve Dutch cost-accounting semantics as values of `dimensionType`, not as separate registers

Kostenplaats MUST be `cost-center` (with budget, `spentToDate`,
`allocatedBudget`, `organizationId`, `responsibleUser`,
`enterpriseActivity`), kostendrager MUST be `cost-object` (hierarchy
without budget), and an operator-defined dimension MUST be `custom` (with
`dataType`, `isHierarchical`, `referenceRegister` / `referenceSchema`).
The former CostProject fields (`projectNumber`, `startDate`, `endDate`,
`totalBudget`, `totalEstimatedCosts`, `externalProjectRef`) MUST be
carried by `project`.

#### Scenario: A custom dimension with a reference list
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testACustomDimensionWithAReferenceListNamesItsSchema (phpunit)

- GIVEN an operator who adds dimension "Region" with `dataType` reference
- WHEN it is saved
- THEN it is a `custom` dimension that names the schema its values come from

### Requirement: REQ-ADIM-003 — Hierarchy SHALL be preserved across all dimension types via the `parentCode` self-relation

`parentCode` MUST point at the `code` of a parent `AnalyticalDimension`
with the same `dimensionType` and `administrationId`, for every type.

#### Scenario: A sub cost center
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testASubCostCenterIsSavedWithItsParentCode (phpunit)

- GIVEN cost center `100` "Operations"
- WHEN cost center `110` is saved with `parentCode: 100`
- THEN `110` sits under `100` in the hierarchy

### Requirement: REQ-ADIM-004 — Segment-P&L and budget aggregations SHALL be re-homed onto the unified register, scoped by `dimensionType`

`AnalyticalDimension` MUST declare `segmentPnl` (non-eliminated GLLine
debit/credit per `costCenterCode`, period and account), `segmentPnlByCostObject`
(the same per `costCarrierCode`, replacing the retired
`KostenDrager.segmentPnl`) and `spentToDate` (GL debits tagged to a
cost center, recursive over its descendants, scoped to
`dimensionType: cost-center`).

#### Scenario: Spend rolls up
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testSpentToDateSumsDebitPostingsOverTheCostCenterAndItsDescendants (phpunit; the aggregation declares the descendant roll-up over parentCode; the engine's summing is not run here)

- GIVEN cost center `110` under `100`, with 500 posted on `110` and 300 on `100`
- WHEN `spentToDate` of `100` is read
- THEN it is 800

### Requirement: REQ-ADIM-005 — The `ondernemingsActiviteit` flag SHALL stay addressable by `VpbBalansLink`

A cost-center dimension MUST carry the ondernemingsactiviteit flag (now
`enterpriseActivity`; Wet modernisering Vpb-plicht), default false, and
`VpbBalansLink.costCenterId` MUST reference the `code` of such a
dimension.

#### Scenario: A Vpb-liable activity
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testTheEnterpriseActivityFlagDefaultsToFalseAndAcceptsTrue (phpunit)

- GIVEN cost center `200` with the enterprise-activity flag set
- WHEN a `VpbBalansLink` names `200`
- THEN the Vpb-balans aggregation groups that activity's accounts under `200`

### Requirement: REQ-ADIM-006 — An idempotent migration SHALL fold existing `CostCenter` and `KostenDrager` objects into the unified register before any register is removed

The repair step `OCA\Shillinq\Repair\UnifyAnalyticalDimensions` (in
`appinfo/info.xml`) MUST copy every `CostCenter` object to
`AnalyticalDimension` as `cost-center` and every `KostenDrager` object as
`cost-object`, matching on `(administrationId, code, dimensionType)`. It
MUST skip records already migrated, leave the source objects in place,
log and continue on a failing record, and report a missing OpenRegister
as a warning without blocking the upgrade.

#### Scenario: Running the migration twice
@e2e exclude covered by tests/Unit/Repair/UnifyAnalyticalDimensionsTest.php::testAnExistingDimensionIsSkippedAndAMissingCodeIsLogged (phpunit)

- GIVEN an instance already migrated
- WHEN the repair step runs again
- THEN no dimension is created or changed
- @e2e exclude covered by UnifyAnalyticalDimensionsTest::testAnExistingDimensionIsSkippedAndAMissingCodeIsLogged (phpunit): with every cost centre and cost object already present as a dimension nothing is saved and the run reports 0 created, 1 skipped for each family

### Requirement: REQ-ADIM-007 — FK references to dimensions by `code` SHALL remain stable across the migration

The migration MUST copy `code` byte-for-byte, so `GLLine.costCenterCode`,
`GLLine.costCarrierCode`, `GLLine.dimensions` and
`VpbBalansLink.costCenterId` keep resolving. A cost center and a cost
object sharing a `code` in one administration MUST both survive.

#### Scenario: Same code, two types
@e2e exclude covered by tests/Unit/Scenario/BookkeepingCostCentersDimensionsScenariosTest.php::testTheSameCodeIsAcceptedAsACostCenterAndAsACostObject (phpunit; the schema accepts one code under both types; the migration itself is not run here)

- GIVEN cost center `A1` and kostendrager `A1` in one administration
- WHEN they are migrated
- THEN two dimensions `A1` exist, one `cost-center` and one `cost-object`
