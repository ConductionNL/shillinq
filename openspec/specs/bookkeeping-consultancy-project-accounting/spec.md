---
status: done
---

# Spec: bookkeeping-consultancy-project-accounting

**Status:** proposed
**Scope:** shillinq
**Tier:** T3 (operations + NL compliance core)
**Depends on:** bookkeeping-general-ledger (T1), bookkeeping-accounts-receivable-core (T2)

## Purpose

This specification defines the requirements for bookkeeping consultancy project accounting in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### REQ-CPA-001: The system SHALL administer multi-project consultancy work as OpenRegister-managed registers

The system SHALL satisfy this requirement: The system SHALL administer multi-project consultancy work as OpenRegister-managed registers.

For administrations of type `mkb` or `zzp` (in particular the
consultancy operator profile — Conduction's own primary customer
profile), shillinq MUST provide multi-project tracking covering:

1. **`Project`** — the project header (offerte → active → on-hold
   → closed → archived).
2. **`ProjectAssignment`** — the per-person assignment to a project
   with rate-card reference.
3. **`BillableHour`** — already declared by T3 bookkeeping-zzp-tax-
   regime as `UrenRegistratie`; CPA reuses with an optional
   `projectId` FK.
4. **`RateCard`** — the rate-card register (junior/medior/senior/
   partner with `effectiveFrom`/`effectiveTo`).
5. **`WipBalance`** — work-in-progress snapshot per project per
   period.

No PHP `ProjectService`, `WipService`, or `RevenueRecognitionService` —
per ADR-031, the state machines, aggregations, calculations are
declarative.

Statutory basis (revenue recognition): RJ 270 (Richtlijnen voor de
Jaarverslaggeving §270 — opbrengsten) + IFRS 15 (for operators
applying full IFRS).

#### Scenario: A non-consultancy admin does not see project menus

- **GIVEN** an administration with `administrationType: "gemeente"`
- **WHEN** the dashboard renders
- **THEN** the Projecten menu MUST NOT appear (gemeenten use
  T3 bookkeeping-subsidie-verantwoording, not project accounting).

#### Scenario: Reviewer confirms no parallel storage

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming `project_`,
  `wip_`, or `revenue_`
- **THEN** no such classes SHALL exist.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testTheAppOwnsNoDatabaseLayerForAnyDomain (phpunit)

### REQ-CPA-002: The `Project` schema SHALL declare a fixed minimum field set

The system SHALL satisfy this requirement: The `Project` schema SHALL declare a fixed minimum field set.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `administrationId` | string | Yes | FK to administration |
| `projectNumber` | string | Yes | Unique per administration |
| `name` | string | Yes | Project name |
| `customerId` | string | Yes | FK to a customer contact record |
| `state` | enum | Yes | `offerte`, `active`, `on-hold`, `closed`, `archived` |
| `startDate` | date | No | Activation date |
| `endDate` | date | No | Target close date |
| `totalContractValue` | number | Yes | Total contracted revenue (operator-set) |
| `totalEstimatedCosts` | number | Yes | Total estimated costs (operator-set; revised over project life) |
| `costsIncurredToDate` | number | Yes | Derived from GL via `x-openregister-aggregations` (REQ-CPA-006) |
| `recognisedRevenue` | number | Yes | Derived via `x-openregister-calculations` (REQ-CPA-007) |
| `billedRevenue` | number | Yes | Derived from invoices (T2 AR) referencing this project |
| `wipBalance` | number | Yes | Derived: `recognisedRevenue - billedRevenue` |
| `recognitionMethod` | enum | Yes | `percentage-of-completion-cost-to-cost`, `percentage-of-completion-output`, `completed-contract` |
| `recognitionStage` | enum | Yes | From `rj-270-stages.json` seed: `initiation`, `execution`, `closeout`, `complete` |

#### Scenario: A minimal project validates
@e2e exclude covered by tests/Unit/Scenario/ConsultancyProjectScenariosTest.php::testAMinimalProjectValidatesAndNeedsItsIdentifyingFields (phpunit)

- **GIVEN** the schema
- **WHEN** an object with `administrationId: "mkb-a"`,
  `projectNumber: "PRJ-2026-001"`, `name: "OR-rollout client X"`,
  `customerId: "cust-1"`, `state: "active"`, `totalContractValue:
  100000`, `totalEstimatedCosts: 70000`, `recognitionMethod:
  "percentage-of-completion-cost-to-cost"`, `recognitionStage:
  "initiation"` is created
- **THEN** validation MUST pass.

### REQ-CPA-003: The `Project` lifecycle SHALL be declarative per ADR-031

The system SHALL satisfy this requirement: The `Project` lifecycle SHALL be declarative per ADR-031.

| From | To | Trigger | Guard |
|---|---|---|---|
| (new) | `offerte` | operator action | none |
| `offerte` | `active` | operator action | `startDate` MUST be set + approval-workflow `requires` (project-administrator + customer-signed-offerte verification SHOULD apply) |
| `active` | `on-hold` | operator action | reason field MUST be set |
| `on-hold` | `active` | operator action | none |
| `active` | `closed` | operator action | `wipBalance` SHOULD be zero (or operator-justified) + final invoice issued (per T2 AR) |
| `closed` | `archived` | calendar trigger (e.g. 12 months post-close) | none |

Per ADR-031 anti-pattern list, shillinq MUST NOT author a
`ProjectLifecycleService`.

#### Scenario: A project with open WIP cannot close cleanly without justification
<!-- @e2e exclude covered by tests/Unit/Guard/ProjectCloseGuardTest.php::testCloseDeniedWithNonZeroWipAndNoJustification (phpunit): the guard is the `close` transition's precondition in the register (resolution asserted by RegisterLifecycleGuardsResolveTest) -->

- **GIVEN** a `Project` in `active` state with `wipBalance: 5000`
- **WHEN** the operator triggers `close`
- **THEN** the transition MUST either fail or surface a warning
  requiring operator justification (per the schema's lifecycle
  precondition).

### REQ-CPA-004: The `ProjectAssignment` schema SHALL declare a fixed minimum field set

The system SHALL satisfy this requirement: The `ProjectAssignment` schema SHALL declare a fixed minimum field set.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `projectId` | string | Yes | FK to `Project.id` |
| `personId` | string | Yes | FK to the assigned person |
| `rateCardId` | string | Yes | FK to a `RateCard` record (rate at assignment time) |
| `recognisedRate` | number | Yes | Snapshot of the rate at assignment (per RJ 270 §3.2.4 — see REQ-CPA-009) |
| `estimatedHours` | number | No | Operator estimate of hours this person spends on this project |
| `startDate`, `endDate` | date | Yes / No | Assignment window |
| `state` | enum | Yes | `planned`, `active`, `completed` |

#### Scenario: A planned assignment can be activated
@e2e exclude covered by tests/Unit/Scenario/ProjectAssignmentActivationScenarioTest.php::testAPlannedAssignmentAndItsActiveFormBothValidate and testTheLifecycleActivatesAPlannedAssignment (phpunit): the assignment validates as planned and as active, and the lifecycle's ungated activate transition leads from planned to active; hours logging that references the assignment is another scenario's concern; seen red with activate leading to completed

- **GIVEN** a `ProjectAssignment` in `state: "planned"`
- **WHEN** the operator transitions to `active`
- **THEN** the save MUST succeed AND `BillableHour` records may
  then reference this assignment's `projectId` + `personId`.

### REQ-CPA-005: The `RateCard` schema SHALL declare per-level rates with effectivity windows

The system SHALL satisfy this requirement: The `RateCard` schema SHALL declare per-level rates with effectivity windows.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `administrationId` | string | Yes | FK to administration |
| `level` | enum | Yes | `junior`, `medior`, `senior`, `partner` (operator-extensible via seed) |
| `currency` | string (ISO 4217) | Yes | |
| `hourlyRate` | number | Yes | Rate per hour |
| `effectiveFrom` | date | Yes | |
| `effectiveTo` | date | No | Nullable (currently-valid) |
| `_meta.source` | string | No | `"seeded"` or `"operator-edited"` |

Default rate-card templates ship as
`lib/Settings/seeds/rate-card-templates.json`. Per ADR-022, no
parallel rate-storage table.

#### Scenario: Two rate cards for the same level can have non-overlapping windows

- **GIVEN** `mkb-a` has a `partner` rate of €180/hour with
  `effectiveFrom: "2025-01-01"`, `effectiveTo: "2025-12-31"`
- **WHEN** a new record is added with `effectiveFrom: "2026-01-01"`,
  `hourlyRate: 195`
- **THEN** the save MUST succeed AND the two records coexist.

<!-- @e2e exclude partly covered by tests/Unit/Service/RateAndRetainerResolverGoldenTest.php::testRateResolutionIsExact (phpunit) — records of one rate card with different effective dates coexist and each answers for its own dates. Not asserted: that saving a second record with a later `effectiveFrom` succeeds (the test reads records, it does not save them) -->

### REQ-CPA-006: Project costs SHALL be derived from GL aggregations, not service-side recompute

The `costsIncurredToDate` field MUST be populated via
`x-openregister-aggregations` over `GLLine` (T1) joined with
`Account` (T1) filtered by `accountType: "expenses"` AND tagged
to the project (via a `projectId` FK on `GLLine` — already part
of T1's optional fields, or added if not). Per ADR-031, no
`ProjectCostAggregationService`.

The project tagging on a `GLLine` happens either:
- Automatically when the line stems from a `BillableHour` with a
  `projectId` (the hours-to-GL recognition posting carries the
  project ref).
- Manually when the operator posts a journal entry with a project
  ref (e.g. reimbursable expenses).

#### Scenario: A project's costs reflect tagged GL postings

- **GIVEN** `Project` `PRJ-001` has €25.000 of GL postings on
  cost accounts tagged with its `projectId`
- **WHEN** `costsIncurredToDate` is read
- **THEN** the value MUST equal €25.000.

### REQ-CPA-007: Recognised revenue SHALL be a declarative calculation per RJ 270 / IFRS 15

The system SHALL satisfy this requirement: Recognised revenue SHALL be a declarative calculation per RJ 270 / IFRS 15.

For `recognitionMethod: "percentage-of-completion-cost-to-cost"`,
the `recognisedRevenue` field MUST be derived via
`x-openregister-calculations`:

```
recognisedRevenue = totalContractValue × (costsIncurredToDate / totalEstimatedCosts)
```

For `recognitionMethod: "percentage-of-completion-output"`, the
calculation uses an output-based percentage (operator-supplied
field `percentageComplete`).

For `recognitionMethod: "completed-contract"`, `recognisedRevenue`
remains `0` until `state: "closed"`, then becomes
`totalContractValue`.

Per ADR-031, no `RevenueRecognitionService`.

Statutory basis: RJ 270 §3.2 + IFRS 15 §B14-B19 (cost-to-cost is
explicitly enumerated as a permissible input method).

#### Scenario: A 50%-complete project recognises 50% revenue

- **GIVEN** `PRJ-001` with `totalContractValue: 100000`,
  `totalEstimatedCosts: 70000`, `costsIncurredToDate: 35000`,
  `recognitionMethod: "percentage-of-completion-cost-to-cost"`
- **WHEN** `recognisedRevenue` is read
- **THEN** the value MUST equal €50.000 (100.000 × 35.000 / 70.000).

<!-- @e2e exclude partly covered by tests/Unit/Service/RevenueRecognitionCalculatorTest.php::testCostToCostPercentageComplete (phpunit) — the cost-to-cost percentage and the revenue from it are pinned (480,000 over 900,000 gives 53.33% and 533,300 of 1,000,000). Not asserted: the scenario's own figures (35,000 over 70,000 giving EUR 50,000) or that a project's `recognisedRevenue` field returns it, which lives in the register -->

#### Scenario: A completed-contract project recognises only on close
<!-- @e2e exclude covered by tests/Unit/Scenario/BookkeepingConsultancyProjectAccountingScenariosTest.php::testACompletedContractProjectRecognisesNothingUntilItIsClosed (phpunit) -->

- **GIVEN** `PRJ-002` with `recognitionMethod:
  "completed-contract"` AND `state: "active"`
- **WHEN** `recognisedRevenue` is read
- **THEN** the value MUST equal `0`.

#### Scenario: Negative percentage is rejected

- **GIVEN** the calculation engine encounters
  `costsIncurredToDate: -5000` (somehow — typically prevented by
  T1's amount validation, but defensive coverage)
- **WHEN** the calculation runs
- **THEN** the engine MUST clamp the percentage to 0 (not produce
  negative recognised revenue).

<!-- @e2e exclude covered by tests/Unit/Service/RevenueRecognitionCalculatorTest.php::testNegativeCostToDateIsZeroPercentComplete and ::testPercentageCompleteClampsAndGuardsZero (phpunit) — a negative cost to date gives 0% complete, so the recognised revenue cannot go negative; the test uses -1000 against an estimate of 900,000, not the scenario's -5000 -->

### REQ-CPA-008: WIP balance SHALL be a derived field and SHOULD snapshot per period via scheduled workflow

`wipBalance = recognisedRevenue - billedRevenue` MUST be available
as a derived field on `Project` via `x-openregister-calculations`.
For period-end reporting, a `WipBalance` register record MUST be
generated by an OR `ScheduledWorkflow` (per ADR-031) at each
period close (T2). One record per project per period.

| `WipBalance` field | Type | Purpose |
|---|---|---|
| `projectId` | string | FK |
| `periodId` | string | FK to `FiscalPeriod` (T2) |
| `recognisedRevenue` | number | Snapshot |
| `billedRevenue` | number | Snapshot |
| `wipBalance` | number | Snapshot |
| `costsIncurredToDate` | number | Snapshot |
| `createdAt` | datetime | Set at snapshot |

#### Scenario: A period close generates WIP snapshots for every active project

- **GIVEN** `mkb-a` closes Q1 2026 (T2 period-close) with 5
  active projects
- **WHEN** the WIP snapshot workflow runs
- **THEN** 5 `WipBalance` records MUST exist with `periodId`
  matching Q1 and the correct per-project values.

### REQ-CPA-009: Multi-rate-card boundaries SHALL snapshot the rate at hour-posting time

The system SHALL snapshot the applicable rate at hour-posting time so multi-rate-card boundaries remain auditable.

When a `BillableHour` is posted with `projectId` set, the system
MUST snapshot the applicable `RateCard.hourlyRate` at write time
into a new field `BillableHour.recognisedRate`. Per RJ 270 §3.2.4
(performance obligations satisfied at transaction-price as of the
date the obligation was satisfied), revenue recognition uses the
rate effective on the date the work was performed, not the date of
invoicing.

#### Scenario: Hours logged before a rate change use the old rate

- **GIVEN** `partner` rate is €180 until 2025-12-31 and €195 from
  2026-01-01
- **WHEN** a partner logs 8 hours on 2025-12-15 (after the rate
  change but for work performed on 2025-12-15)
- **THEN** `BillableHour.recognisedRate` MUST equal 180 (the
  rate effective on the work date, per RJ 270 §3.2.4).

<!-- @e2e exclude partly covered by tests/Unit/Service/RateAndRetainerResolverGoldenTest.php::testRateResolutionIsExact (phpunit, golden file rate-resolver-golden.json) — the rate in force on the work date is the one used: 15 March gets the March record, 1 April the later one, February the January one. Not asserted: the scenario's EUR 180 and EUR 195 partner rates, or that `BillableHour.recognisedRate` stores the result when hours are logged -->

### REQ-CPA-010: Project P&L SHALL be a declarative aggregation, not a service

A `projectPnl` aggregation MUST be declared via
`x-openregister-aggregations` returning, per project:

- `recognisedRevenue` (from REQ-CPA-007)
- `costsIncurredToDate` (from REQ-CPA-006)
- `grossMargin` (derived: `recognisedRevenue - costsIncurredToDate`)
- `grossMarginPercentage` (derived: `grossMargin / recognisedRevenue × 100`)

Per ADR-031, no `ProjectPnlService`.

#### Scenario: A project's P&L is queryable

- **GIVEN** `PRJ-001` with `recognisedRevenue: 50000` and
  `costsIncurredToDate: 35000`
- **WHEN** the `projectPnl` aggregation is queried
- **THEN** the result MUST contain `grossMargin: 15000` and
  `grossMarginPercentage: 30`.

### REQ-CPA-011: Utilisation SHALL be a declarative calculation per person per period

A `utilization` derived field MUST be available per person per
period via `x-openregister-calculations`:

```
utilization = billableHoursThisPeriod / capacityHoursThisPeriod × 100
```

The result is a percentage, rounded to one decimal. Billable hours
are the person's billable hour entries in the period that were not
rejected. `capacityHoursThisPeriod` is the assignment's
`capacityHoursPerWeek` (default 40) times the weeks in the period,
counted as the weekdays in the period divided by five. Holidays and
leave are not subtracted. Per ADR-031, no `UtilizationService`.

#### Scenario: A 75% utilisation surfaces

- **GIVEN** `user-1` is assigned to a project at 40 hours a week
  for Q1 2026, which has 64 weekdays, so a capacity of
  `40 × 64 / 5 = 512` hours
- **AND** `user-1` has 384 approved billable hours in Q1 2026
- **WHEN** the utilisation for Q1 2026 is read
- **THEN** the utilisation of `user-1` MUST be 75 (a percentage),
  with 384 billable hours and 512 capacity hours

@e2e exclude computation, not a page: covered by tests/Unit/Service/ProjectUtilisationTest.php::testASeventyFivePercentUtilisationSurfaces (phpunit)

<!-- @e2e exclude partly covered by tests/Unit/Service/ProjectUtilisationTest.php::testUtilisationPerAssignedPerson (phpunit) — utilisation is billable hours over capacity hours for the quarter per assigned person (73.2% for 300 of 409.6 hours), drafts and rejected hours aside. Spec drift: the code derives capacity from weekdays and the assignment's hours per week, with no holiday hours, and answers a percentage; the scenario's 130 of 508 hours (about 0.26) and its title of 75% disagree with each other and are not used -->

### REQ-CPA-012: Project administration SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare navigation entries:

- `Projecten > Overzicht` — `type: index` on `Project`.
- `Projecten > Detail` — `type: detail` on `Project`, surfacing
  P&L, WIP, recognised vs billed revenue, assignments grid, hour
  rollup.
- `Projecten > Tarieven` — `type: index` on `RateCard`.
- `Projecten > Utilisatie` — `type: dashboard` showing the
  utilisation widget.

Visibility predicated on `administrationType ∈ {mkb, zzp}` AND
operator role `project-administrator` granted.

#### Scenario: A project-administrator drills into a project

- **GIVEN** a `project-administrator` opens the Projecten index
- **WHEN** they click a row
- **THEN** the detail page MUST render via `CnDetailPage` with
  the project's lifecycle state, P&L, WIP, assignments, and
  recent hours.

### REQ-CPA-013: A project-utilisation dashboard widget SHALL be declared via `x-openregister-widgets`

A widget MUST be declared via `x-openregister-widgets` showing
per-person utilisation for the current period (with green/yellow/
red bands at >80%, 50–80%, <50%). Consumable by `CnDashboardPage`.
No bespoke Vue.

#### Scenario: The dashboard renders the utilisation widget

- **GIVEN** a `project-administrator` opens the shillinq dashboard
- **WHEN** the page renders
- **THEN** the utilisation widget MUST display a row per person
  assigned to a project this period.

### REQ-CPA-014: Audit trail and retention SHALL be consumed from OR's abstractions

The system SHALL satisfy this requirement: Audit trail and retention SHALL be consumed from OR's abstractions.

Every `Project`, `ProjectAssignment`, `RateCard`, and `WipBalance`
operation MUST be audited via OR's audit-trail-immutable (ADR-022).
Retention MUST be declared via
`x-openregister-lifecycle.retention: { rule: "selectielijst:5.1.2" }`
(financial records — 7 years).

#### Scenario: A historical project remains queryable

- **GIVEN** a `Project` closed in 2020
- **WHEN** queried in 2026 (within 7-year retention)
- **THEN** the record MUST be returned with full audit trail.

### Requirement: An assignment knows its logged hours (REQ-PHB-001)

`ProjectAssignment` SHALL carry `loggedHours`, kept equal to the sum of the
hours booked on it within seconds of each booking, change or removal, and a
calculated `hoursUsedPercent` against `estimatedHours`.

#### Scenario: A booking updates the assignment

- GIVEN a.bakker's assignment on "Herinrichting Wmo-loket" with 90 of 120 hours logged
- WHEN 6 hours are booked on it
- THEN the project detail page shows 96 hours logged and 80 percent used

### Requirement: The project owner is warned at 80 and 100 percent (REQ-PHB-002)

The project owner SHALL receive a notification when an assignment's used
percentage reaches 80 and when it reaches 100, once per threshold until the
estimate changes.

@e2e exclude backend/notification: the warning is a declared notification on a flag the listener writes, asserted by AssignmentHoursListenerTest, not the browser

#### Scenario: The first warning

- GIVEN the assignment at 75 percent
- WHEN a booking takes it to 80 percent
- THEN j.devries receives a notification naming the project, the consultant and 96 of 120 hours
- AND a further booking at 85 percent sends no second 80 percent warning

<!-- @e2e exclude partly covered by tests/Unit/Service/Project/AssignmentHoursTest.php::testTheBudgetRaisesFlagsAtTheirThresholdAndKeepsThem (phpunit) — the 80 percent flag is raised at exactly 80 percent, not at 79, and a raised flag stays raised, which is what stops a second warning. Not asserted: the notification to j.devries naming the project, the consultant and the hours, or that a booking at 85 percent sends nothing -->

### Requirement: Projects over budget can be found (REQ-PHB-003)

The projects list SHALL offer a filter for projects with an assignment over
100 percent, and the project page SHALL show estimated, logged and remaining
hours per assignment and in total.

#### Scenario: A manager lists projects over budget

- GIVEN one project with an assignment at 104 percent
- WHEN the manager filters the projects list on over budget
- THEN that project is listed
