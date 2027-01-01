---
status: done
---

# Spec: bookkeeping-waterschappen-bbv-variant

**Status:** proposed
**Scope:** shillinq
**Tier:** T4-specialized (NL gov sector)
**Depends on:** bookkeeping-bbv-compliance

## Purpose

This specification defines the requirements for bookkeeping waterschappen bbv variant in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-WSB-001: The system SHALL support a `bbvVariant: 'waterschap'` overlay on the existing BBV-compliance register

The system SHALL satisfy this requirement: The system SHALL support a `bbvVariant: 'waterschap'` overlay on the existing BBV-compliance register.

The `Account`, `BBVProgramma`, and any other schemas declared by the
T3 `bookkeeping-bbv-compliance` spec MUST gain an optional
`bbvVariant` field (enum `gemeente | waterschap | provincie`,
default `gemeente`). When `bbvVariant: waterschap` is set, the
records MUST be interpreted under the BBVW (BBV-Waterschappen)
regulatory framework. Variants MUST be schema overlays per ADR-031
— no parallel `WaterschapAccount` register or PHP service class
(per ADR-022 anti-pattern list).

#### Scenario: A waterschap administration is provisioned with the variant flag

- **GIVEN** a fresh shillinq install
- **WHEN** the operator configures the administration as a
  `waterschap` via the manifest sector switch
- **THEN** every newly seeded `Account` and `BBVProgramma` record
  MUST carry `bbvVariant: 'waterschap'`; **AND** existing
  gemeente-seeded records in the same install MUST remain unaffected.

#### Scenario: An unknown bbvVariant is rejected
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testAnAccountWithAnUnknownBbvVariantFailsOnTheEnum (phpunit)

- **GIVEN** the schema is loaded
- **WHEN** an `Account` with `bbvVariant: 'rijksoverheid'` is saved
- **THEN** the save MUST fail with an enum-violation error.

### REQ-WSB-002: The system SHALL declare the BBVW programma-indeling per `kostentoedeling` rather than per `taakveld`

The system SHALL satisfy this requirement: The system SHALL declare the BBVW programma-indeling per `kostentoedeling` rather than per `taakveld`.

BBVW groups postings by `kostentoedeling` (the BBVW handleiding's
canonical cost-attribution buckets — watersysteembeheer,
zuiveringsbeheer, etc.) instead of the gemeente `taakveld` shape.
The `BBVProgramma` schema MUST gain a `programmaStructure` enum
field (`taakveld | kostentoedeling`) discriminating the
classification used per record. Aggregations rolled up to the
programma level MUST honour the discriminator.

#### Scenario: A waterschap posting rolls up by kostentoedeling

- **GIVEN** a waterschap administration with the BBVW programma
  seed loaded
- **WHEN** a `GLLine` is posted with `programmaCode: 'watersysteem-
  beheer'`
- **THEN** the programma-level aggregation MUST roll up under
  the `kostentoedeling` structure (not the `taakveld` structure),
  visible in the IV3-extraction surface.

### REQ-WSB-003: The system SHALL ship a BBV-Waterschappen programma seed (`bbv-waterschappen-programmas-2026.json`)

The seed file MUST live at
`lib/Settings/seeds/bbv-waterschappen-programmas-2026.json`, MUST
carry an SPDX header (EUPL-1.2 + Copyright Conduction B.V.) inside
the docblock per `feedback_spdx-in-docblock.md`, MUST carry an
`_meta` block (`source: 'BBVW handleiding'`, `year: 2026`), and
MUST contain the canonical BBVW kostentoedeling cluster headers
(watersysteembeheer, zuiveringsbeheer, wegenbeheer,
muskusratbestrijding, etc.). Seed loading MUST be idempotent on
repair-step re-run per the T1 pattern (REQ-CoA-007).

#### Scenario: Seed file validates and seeds idempotently
@e2e exclude a repair step or migration run at install/upgrade, no screen

- **GIVEN** a fresh waterschap install
- **WHEN** the repair step runs
- **THEN** the BBVW programma records appear in the `BBVProgramma`
  register; **AND** re-running the repair step MUST NOT duplicate
  records or overwrite operator edits.

### REQ-WSB-004: The system SHALL declare a `WaterBoardLevyPosting` register for the three sector-specific belastingen

The system SHALL satisfy this requirement: The system SHALL declare a `WaterBoardLevyPosting` register for the three sector-specific belastingen.

Waterschapsbelastingen consist of three distinct heffingen:
`watersysteemheffing`, `zuiveringsheffing`, and
`verontreinigingsheffing`. Each MUST be expressible as a posting
type via a `WaterBoardLevyPosting` register with fields:
`heffingType` (enum), `aanslagJaar` (integer),
`tariefGrondslag` (string — the canonical grondslag e.g.
"vervuilingseenheden"), `tarief` (number ≥ 0), `aanslagBedrag`
(number ≥ 0), `journalEntryId` (FK to the materialised journal).
The register MUST NOT carry its own ledger lines — the heffing
materialises a regular balanced `GLTransaction` per T1
REQ-GL-001.

#### Scenario: A zuiveringsheffing aanslag materialises a balanced journal entry

- **GIVEN** the waterschap administration with the heffing-posting
  schema declared
- **WHEN** a `WaterBoardLevyPosting` with
  `heffingType: 'zuiveringsheffing'`, `aanslagBedrag: 1500.00` is
  saved with `state: 'posted'`
- **THEN** a `JournalEntry` of subtype `manual` MUST be
  materialised with a balanced 2-line GLTransaction; **AND** the
  journal MUST reference the heffing-posting via
  `sourceReference`.

<!-- @e2e exclude covered in part by tests/Unit/Lifecycle/Action/LevyPostingTest.php::testPurificationLevyBecomesTwoBalancedManualLines (phpunit: a purification levy of 1500.00 maps to a manual journal entry with one debit and one credit line of 150000 cents), ::testTheRegisterBooksTheLevyOnPost (the post transition runs MaterialiseGlTransactionAction with the levy source) and ::testTheLedgerActionSupportsTheLevyPostingSource. The schema is now WaterBoardLevyPosting with English property names. Not asserted: the `sourceReference` WaterBoardLevyPosting:<id> on the written transaction, which the action stamps in its posting header -->

### REQ-WSB-005: The system SHALL apply the BBVW-specific EMU-saldo exclusion rules in the EMU computation

The system SHALL satisfy this requirement: The system SHALL apply the BBVW-specific EMU-saldo exclusion rules in the EMU computation.

Per the EMU-bijlage waterschappen handleiding, certain heffingen
and reserveringen are **excluded** from the waterschap EMU-saldo
(e.g. de verontreinigingsheffing aanslag-vorming wordt op andere
wijze meegenomen). The EMU calculation declared in
`bookkeeping-emu-reporting` MUST honour an
`emuExclusionRule` field on `WaterBoardLevyPosting` that excludes
or includes specific heffingen from the EMU rollup. Default values
MUST match the 2026 BBVW handleiding.

#### Scenario: Excluded heffing does not contribute to EMU-saldo

- **GIVEN** a waterschap administration with
  `WaterBoardLevyPosting` records carrying
  `emuExclusionRule: 'excluded'` on the verontreinigingsheffing
  records per the BBVW handleiding
- **WHEN** the EMU-saldo aggregation runs for the period
- **THEN** the excluded postings MUST NOT contribute to the
  computed saldo; **AND** an audit trail entry MUST record the
  exclusion rationale.

<!-- @e2e exclude partly covered by tests/Unit/Guard/EmuCalculatorTest.php::testIncludedLineContributesAndExcludedLineIsOmitted (phpunit) — a ledger line marked as excluded adds nothing to the sector saldo while an included one does. Spec drift: the calculator reads the rule from the ledger line (`emuInclusionRule`: excluded, partial or included), not an `emuExclusionRule` on a `WaterschapHeffingPosting`, and no audit trail entry records the exclusion rationale -->

### REQ-WSB-006: Waterschappen sector view SHALL be reachable through a feature-flag-controlled manifest navigation entry

`src/manifest.json` MUST declare a feature-flag-controlled menu
entry (`featureFlags.gov-waterschap`) under
`Bookkeeping > Waterschapsbelastingen` with a `type: index` page
binding to the `WaterBoardLevyPosting` register and a
`type: detail` page rendering the heffing fields + the materialised
journal-entry link. Per ADR-024 Tier-4, no bespoke Vue files —
rendering uses generic `CnIndexPage` / `CnDetailPage`.

#### Scenario: Feature flag toggles visibility

- **GIVEN** the manifest declares `featureFlags.gov-waterschap`
- **WHEN** the feature flag is OFF
- **THEN** the Waterschapsbelastingen menu entry MUST NOT render.
- **WHEN** the flag is ON
- **THEN** the entry MUST appear under Bookkeeping.

**Programme compliance (BBVProgramme / BudgetBBVMapping).**

Written from the code for the twelve archived
`bookkeeping-waterschappen-bbv-variant-NN` slices (archived 2026-06-14). These slices built a
programme-budget compliance layer next to the `bbvVariant` overlay above:
register fragments `bookkeeping-waterschappen-bbv-variant-01/02/03`,
`BbvAllocationValidationListener`, `ComplianceService`,
`BBVDashboardController`, `BudgetBBVMappingController`, the manifest
fragments `-04-manifest-routes` and `-07-mapping-detail`, and
`src/components/{Dashboard/BBVComplianceDashboard,BudgetBBVMapping/*}.vue`.

### Requirement: The system SHALL declare a BBVProgramme register

`BBVProgramme` MUST hold `programmeCode`, `programmeName`, `description`,
`fiscalYear`, `status` and `administrationId`, all but `description`
required: one record per programme per fiscal year and administration.

#### Scenario: A programme is registered

- GIVEN administration `ws-1`
- WHEN programme `1.1` "Watersysteem" is saved for fiscal year 2026
- THEN it is stored as an active `BBVProgramme` of `ws-1`
<!-- @e2e exclude covered by tests/Unit/Service/BbvProgrammeRegisterSchemaTest.php::testAProgrammeIsRegisteredAsAnActiveProgrammeOfItsAdministration and ::testAProgrammeWithoutItsAdministrationIsRefused (phpunit) — programme 1.1 Watersysteem for 2026 of ws-1 passes the merged BBVProgramme schema and starts active; without its administration it is refused -->

### Requirement: The system SHALL declare a BudgetBBVMapping register

`BudgetBBVMapping` MUST allocate a GL account to a programme:
`glAccountNumber`, `glAccountBudgetCents`, `programmeCode`,
`allocationPercentage`, `fiscalYear`, `effectiveFrom`, `effectiveTo` and
`administrationId` (all but the budget and `effectiveTo` required).

#### Scenario: One account split over two programmes

- GIVEN GL account 4100
- WHEN 60% is mapped to programme 1.1 and 40% to programme 1.2
- THEN both mappings are stored for that account and year

<!-- @e2e exclude partly covered by tests/Unit/Security/BbvAllocationValidationListenerTest.php::testOverAllocationIsRefused (phpunit) — with 60% already mapped on an account for the year, a second mapping that fits in the remaining room passes the guard and one that exceeds it is refused. Not asserted: the two mappings being stored for programmes 1.1 and 1.2 (the test calls the guard, not the save), or the scenario's account 4100 -->

### Requirement: The system SHALL provide demo seed data for BBV programmes and mappings

`BbvAdministrationSeedService` MUST seed an administration's demo
programmes and budget mappings, and its RGS-to-BBV account mapping, from
`lib/Settings/seeds/`.

#### Scenario: A new administration starts with examples

- GIVEN a new administration with the BBV seeds enabled
- WHEN the seeds run
- THEN its demo programmes and mappings exist

### Requirement: The system SHALL compute BBV compliance status via a declarative aggregation

`BBVProgramme` MUST declare the aggregations `totalBudget` (sum of mapped
account budget × allocation%), `ytdSpend` (mapped GL spend from the start
of the fiscal year to today × allocation%), `utilization` (ytdSpend /
totalBudget) and `complianceStatus`: `unconfigured` without a mapped
budget, `on-track` up to 75%, `at-risk` above 75% up to 90%, and
`non-compliant` above 90%. The status is computed at query time and never
stored.

#### Scenario: Exactly 90% is at risk

- GIVEN a programme with a budget of 100,000 and 90,000 spent this year
- WHEN its compliance is read
- THEN `utilization` is 0.90 and `complianceStatus` is `at-risk`

@e2e exclude covered by tests/Unit/Scenario/BbvComplianceStatusScenariosTest.php::testExactlyNinetyPercentIsAtRisk (phpunit): the shipped utilization expression gives 90,000 / 100,000 = 0.90 and the shipped status expression puts 0.90 at at-risk; it fails when the boundary becomes a strict comparison. The aggregation engine evaluating the expression is OpenRegister's and is not driven here

### Requirement: Compliance status SHALL update as GL transactions are recorded

`ComplianceService` MUST cache a programme's `{utilization, status,
budget, ytdSpend}` for one hour, and the cache MUST be invalidated when a
GL transaction or GL line is created or updated
(`GLTransactionComplianceCacheListener`).

#### Scenario: A new posting shows at once

- GIVEN a cached on-track programme
- WHEN a posting on a mapped account pushes it over 75%
- THEN the next dashboard read shows `at-risk`

@e2e exclude covered in part by tests/Unit/Listener/GLTransactionComplianceCacheListenerTest.php::testAWatchedObjectClearsTheCache (phpunit: a created or updated GL transaction or line clears the compliance cache) and tests/Unit/Service/ComplianceServiceTest.php::testInvalidateAllClearsEveryCachedEnvelope (phpunit: clearing drops every cached envelope). The next read recomputing at-risk from the new posting is the aggregation engine's and is not driven here

### Requirement: The system SHALL validate BBV programme data at the schema level

`programmeCode` MUST match `^\d+\.\d+(\.\d+)?$` (at most 32 characters),
`programmeName` MUST be 1 to 255 characters, and `fiscalYear` MUST be
between 1900 and 2100. A programme code MUST be unique per administration
and fiscal year (`BbvAllocationValidationListener`, on every save path).

#### Scenario: A duplicate code is refused

- GIVEN programme 1.1 for 2026 in `ws-1`
- WHEN a second programme 1.1 for 2026 is saved in `ws-1`
- THEN the save is refused

@e2e exclude covered by tests/Unit/Security/BbvAllocationValidationListenerTest.php::testDuplicateProgrammeCodeIsRefused (phpunit)

### Requirement: The system SHALL validate BudgetBBVMapping data at the schema level

`glAccountNumber` MUST be non-empty, `allocationPercentage` MUST be
between 0 and 100 in steps of 0.01, and `effectiveFrom` / `effectiveTo`
MUST be `YYYY-MM-DD` dates. The mapped account MUST belong to the
mapping's administration.

#### Scenario: An account of another administration

- GIVEN account 4100 exists only in administration `ws-2`
- WHEN a mapping for `ws-1` names account 4100
- THEN the save is refused

@e2e exclude covered by tests/Unit/Security/BbvAllocationValidationListenerTest.php::testUnknownAccountIsRefused (phpunit): a mapping for administration B that names account 4000, which exists only in administration A, is refused with the unknown account message

### Requirement: The system SHALL enforce that per-account allocation does not exceed 100%

The allocations of one GL account in one fiscal year MUST add up to at
most 100% (0.1% rounding room), checked on save by
`BbvAllocationValidationListener`.

#### Scenario: Over-allocation

- GIVEN account 4100 mapped 60% and 40% for 2026
- WHEN a third mapping of 5% for 2026 is saved
- THEN the save is refused

### Requirement: The system SHALL expose BBV navigation entries via the manifest

The manifest MUST declare the "BBV" menu entry with the page
`BBVComplianceDashboard` (`/bbv-dashboard`), the Budget Mapping index
`BudgetBBVMappings` (`/budget-mappings`) and the detail
`BudgetBBVMappingDetail` (`/budget-mappings/:id`).

#### Scenario: Opening the dashboard from the menu

- GIVEN a bookkeeper of a water board
- WHEN they click BBV
- THEN the BBV compliance dashboard opens in the app shell

### Requirement: The system SHALL register BBV page routes with explicit auth

The data endpoints MUST live under `/api/` (`GET /api/bbv-dashboard`,
`GET /api/budget-mappings`, `GET /api/budget-mappings/{id}`), each
`#[NoAdminRequired]`, so that the page routes stay with the SPA; mapping
writes go through OpenRegister's object endpoints.

#### Scenario: The page route is not swallowed by JSON
@e2e exclude covered in part by tests/Unit/Scenario/BbvDashboardPageRouteScenarioTest.php::testTheDashboardPageRouteBelongsToTheAppShellAndItsDataToApi (phpunit): the manifest declares the page route /bbv-dashboard, no server route is declared at that path, and the data route is /api/bbv-dashboard. Not asserted: the browser navigation itself and the shell fetching the endpoint

- GIVEN a browser navigating to `/apps/shillinq/bbv-dashboard`
- WHEN the page loads
- THEN the app shell renders and fetches `/api/bbv-dashboard`

### Requirement: The system SHALL render the BBV Compliance Dashboard with four widgets

The dashboard MUST show key compliance metrics, the compliance status
distribution, YTD cumulative spend per programme and programme
utilization (and realisation per task field), scoped by administration
and fiscal year.

#### Scenario: A water board's year at a glance

- GIVEN three programmes with mappings
- WHEN the dashboard opens for FY 2026
- THEN the metrics, status distribution, spend trend and utilization table show those programmes

### Requirement: The programme table SHALL link rows to programme detail

Clicking a row of the programme utilization table MUST open that
programme's budget mappings (`BudgetBBVMappingDetail`) and emit
`row-click` for embedding pages.

#### Scenario: Drill down

- GIVEN the programme table
- WHEN the bookkeeper clicks programme 1.1
- THEN its budget mappings open

### Requirement: The system SHALL provide a Budget Mapping index page

`BudgetBBVMappingIndex` MUST list the budget mappings of the active
administration.

#### Scenario: All mappings in one list

- GIVEN five mappings
- WHEN the Budget Mappings page opens
- THEN all five are listed

### Requirement: The index SHALL navigate to create and detail flows

The index's Add button MUST open the detail with `id=new`, and a row
click MUST open that mapping's detail.

#### Scenario: Adding a mapping

- GIVEN the Budget Mappings page
- WHEN the bookkeeper presses Add
- THEN an empty "New Budget Mapping" form opens

### Requirement: The system SHALL provide a Budget Mapping detail page with CRUD

`BudgetBBVMappingDetail` MUST create, edit and delete a mapping (account,
programme, allocation %, effective from/to, status active or archived),
confirm each with "Mapping created.", "Mapping saved." or "Mapping
deleted.", and show the mapping's audit trail.

#### Scenario: Editing an allocation

- GIVEN a mapping of 60%
- WHEN the bookkeeper changes it to 55% and saves
- THEN "Mapping saved." is shown and the audit trail lists the change

### Requirement: The system SHALL expose a compliance service that reads the declarative aggregation

`ComplianceService::computeComplianceStatus` MUST read `totalBudget`,
`ytdSpend`, `utilization` and `complianceStatus` from the programme's
aggregation and never recompute the formulas.

#### Scenario: The service mirrors the aggregation

- GIVEN a programme whose aggregation reports `non-compliant`
- WHEN the service is asked for its status
- THEN it returns `non-compliant` with the same utilization
<!-- @e2e exclude covered by tests/Unit/Service/ComplianceServiceTest.php::testNonCompliantSpendLevel (phpunit) — a programme whose aggregation reports non-compliant at 0.96 comes back from the service as non-compliant at 0.96 -->

### Requirement: The dashboard controller SHALL return the widget-data envelope

`GET /api/bbv-dashboard` MUST return the widget envelope built by
`BBVComplianceWidget` from the service, with a translated refusal for an
anonymous caller.

#### Scenario: The dashboard reads one envelope

- GIVEN a signed-in bookkeeper
- WHEN the dashboard loads
- THEN one request to `/api/bbv-dashboard` returns all widget data

<!-- @e2e exclude partly covered by tests/Unit/Controller/BbvProgrammeBudgetControllerTest.php::testUnfilteredRequestAnswersTheEnvelopeWithNoFilters and ::testAnonymousCallerIsRefused, and tests/Unit/Controller/BBVDashboardControllerTest.php::testServerDerivesAdministrationFromSession and ::testAnonymousIsRejected (phpunit) — one controller call answers with the whole envelope, for the administration the server derives from the session, and an anonymous caller is refused. Not asserted: that the route is `/api/bbv-dashboard` or that every widget reads only this one request -->

### Requirement: BBV queries and views SHALL be scoped to the active fiscal year

The dashboard MUST use the active fiscal year
(`FiscalYearContextService`) unless a `fiscalYear` is given, and show it
as "FY {year}".

#### Scenario: Last year

- GIVEN the active fiscal year 2026
- WHEN the dashboard is asked for 2025
- THEN it shows FY 2025 figures

<!-- @e2e exclude partly covered by tests/Unit/Controller/BbvProgrammeBudgetControllerTest.php::testDeclaredFiltersReachTheService and tests/Unit/Service/BbvProgrammeBudgetServiceTest.php::testCommitmentsFromAnotherFiscalYearAreNotCounted (phpunit) — a fiscal year of 2025 reaches the service as 2025, and commitments of another fiscal year stay out of the figures. Not asserted: the 2025 figures themselves on the dashboard -->

### Requirement: All BBV user-facing strings SHALL be translated in English and Dutch

Every string of the dashboard, the mapping pages and the controller
refusals MUST be wrapped in `t('shillinq', …)` and present in the English
and Dutch catalogues.

#### Scenario: A Dutch user

- GIVEN a user with language `nl`
- WHEN the BBV dashboard opens
- THEN its titles are Dutch

### Requirement: The BBV capability SHALL be covered by unit and integration tests

Unit tests MUST cover the allocation listener, the compliance status
thresholds and the BBV seeds (`BbvAllocationValidationListener*Test`,
`ComplianceStatusGoldenTest`, `SettingsServiceBbvSeedGoldenTest`).

#### Scenario: The 90% boundary is pinned

- GIVEN the compliance status golden test
- WHEN it runs
- THEN 0.75 is on-track, 0.90 at-risk and above 0.90 non-compliant

@e2e exclude covered by tests/Unit/Scenario/BbvComplianceStatusScenariosTest.php::testTheBoundariesAreOnTrackAtSeventyFiveAtRiskAtNinetyAndNonCompliantAbove (phpunit): thresholds read from the register give on-track at 75%, at-risk just above it and at exactly 90%, non-compliant above 90%, and unconfigured with no budget. The golden test the scenario names pins the service's envelope handling, not these thresholds

### Requirement: The BBV UI flows SHALL be covered by browser and smoke tests

`tests/e2e/waterschappen-bbv-variant.spec.ts` MUST cover the UI flows and
`tests/e2e/waterschappen-bbv-routes-smoke.spec.ts` MUST assert 200 on the
data endpoints and navigate the three page routes.

#### Scenario: The smoke test catches a swallowed page

- GIVEN a page route served as JSON
- WHEN the smoke spec navigates it
- THEN the spec fails

### Requirement: The BBV capability SHALL be documented and deduplicated

`docs/Technical/waterschappen-bbv-variant.md` MUST describe the registers,
aggregation, validation and pages.

#### Scenario: A developer finds the thresholds
@e2e exclude covered by tests/Unit/Scenario/BbvDashboardPageRouteScenarioTest.php::testTheTechnicalDocNamesTheSeventyFiveAndNinetyPercentThresholds (phpunit): docs/Technical/waterschappen-bbv-variant.md names the on-track limit at 75% and the at-risk limit at 90%

- GIVEN the technical doc
- WHEN a developer looks up the compliance buckets
- THEN the 75% and 90% thresholds are there
