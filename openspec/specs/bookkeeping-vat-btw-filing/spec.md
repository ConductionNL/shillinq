---
status: done
---

# Spec: bookkeeping-vat-btw-filing

**Status:** done
**Scope:** shillinq
**Tier:** T3 (operations + NL compliance core)
**Depends on:** bookkeeping-general-ledger (T1), bookkeeping-period-close (T2)
**OpenSpec changes**:
- [bookkeeping-vat-btw-filing](../../changes/archive/2026-06-14-bookkeeping-vat-btw-filing/) _(archived 2026-06-14)_
- [add-shillinq-bookkeeping-operations](../../changes/archive/2026-06-14-add-shillinq-bookkeeping-operations/) _(archived 2026-06-14)_
- [btw-suppletie-detection](../../changes/archive/2026-07-13-btw-suppletie-detection/) _(archived 2026-07-13)_

## Purpose

This specification defines the requirements for bookkeeping vat btw filing in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### Requirement: REQ-VBTW-001 — The system SHALL store BTW returns as an OpenRegister-managed `VatReturn` register

BTW (omzetbelasting) periodic returns MUST be declared as a register
in `lib/Settings/shillinq_register.json` per ADR-024, with the
`VatReturn` schema as the canonical entity. No custom PHP model, no
custom database table, no parallel storage (ADR-022 anti-pattern
list applies). The register is exposed through OpenRegister's
generic CRUD HTTP surface; shillinq adds no per-app controller for
BTW filing.

Statutory basis: Wet OB 1968 (Wet op de omzetbelasting) art. 14 +
14a + 17 (periodieke aangifte; ICP; suppletie).

#### Scenario: Reviewer confirms no parallel storage
<!-- @e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testTheAppOwnsNoDatabaseLayerForAnyDomain (phpunit) — lib/Db holds no PHP class, no class extends a mapper or entity, and the app declares no table or migration, so no `vat_` table or mapper can exist -->

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming `vat_`,
  `btw_`, or `aangifte_`
- **THEN** no such classes SHALL exist; all VAT data flows through
  the OR object API.

#### Scenario: A BTW return is created via OR's generic API
<!-- @e2e exclude partly covered by tests/Unit/Service/VatBtwFilingFragmentTest.php::testFragmentDeclaresVatRegisters and ::testVatReturnDeclaresLifecycle (phpunit) — the register fragment declares the return schema (`BtwAangifte`) and its lifecycle, and tests/e2e/vat-return-create-draft.spec.ts saves a draft through the app's form. No test names the `vat-administrator` role on the save -->

- **GIVEN** shillinq is installed and the `VatReturn` schema is loaded
- **WHEN** an authenticated `vat-administrator` POSTs a draft return
  to `/index.php/apps/openregister/api/objects/shillinq/VatReturn`
- **THEN** the save MUST succeed via OR's generic endpoint, with no
  shillinq-side controller in the call path.

### Requirement: REQ-VBTW-002 — The `VatReturn` schema SHALL declare a fixed minimum field set

The schema MUST declare the following fields. Additional fields MAY
be added later (additive only).

Schema.org annotation: `schema:Invoice` (the filing object — a periodic statement of VAT owed/refundable; the closest Schema.org type for a statutory monetary declaration. The act of filing is covered by REQ-VBTW-010's workflow.)

| Field | Type | Required | Purpose |
|---|---|---|---|
| `administrationId` | string | Yes | FK to the administration owning the return |
| `periodType` | enum | Yes | `month` or `quarter` (operator-configured per administration) |
| `periodStart` | date | Yes | First day of the BTW period |
| `periodEnd` | date | Yes | Last day of the BTW period |
| `rubrieken` | object | Yes | The 7 standard BTW rubrieken (1a, 1b, 1c, 1d, 1e, 2a, 3a, 3b, 3c, 4a, 4b, 5a, 5b, 5c, 5d, 5e, 5f, 5g) per Belastingdienst aangifteformulier — each with `omzet` and (where applicable) `btw` |
| `dueSalesTax` | number | Yes | Calculated total payable; derived via `x-openregister-calculations` from rubrieken |
| `inputVat` | number | Yes | Input VAT deductible; derived from GL postings |
| `payableOrRefund` | number | Yes | Net payable (positive) or refund (negative) |
| `state` | enum | Yes | `draft`, `submitted`, `accepted`, `rejected`, `corrected` |
| `submittedAt` | datetime | No | Set on transition to `submitted` |
| `acceptedAt` | datetime | No | Set on receipt of Belastingdienst ack |
| `digipoortMessageId` | string | No | SBR message identifier returned by Digipoort |
| `attachmentUri` | string | No | docudesk URI of the rendered aangifte PDF |
| `correctionOf` | string | No | FK to a prior `VatReturn.id` this one supersedes (only on `corrected`) |

#### Scenario: A minimal draft return validates

- **GIVEN** the `VatReturn` schema
- **WHEN** an object with `administrationId: "adm-1"`, `periodType:
  "quarter"`, `periodStart: "2026-01-01"`, `periodEnd: "2026-03-31"`,
  `rubrieken: {...}`, `state: "draft"` is validated
- **THEN** validation MUST pass.

#### Scenario: A submitted return without `submittedAt` is rejected

@e2e exclude spec drift, pinned by tests/Unit/Scenario/BookkeepingVatBtwFilingScenariosTest.php::testTheSubmitTransitionGuardsTheBalanceNotSubmittedAt (phpunit): the submit transition has a balance precondition and no submittedAt rule, so a submitted return without submittedAt is not rejected by the schema; the guard also still reads the old field names, which the new story names

- **GIVEN** the schema's lifecycle precondition on the `submit` transition
- **WHEN** an object claiming `state: "submitted"` is saved without
  `submittedAt`
- **THEN** the save MUST fail with a precondition error.

### Requirement: REQ-VBTW-003 — BTW rate seed data SHALL be loaded as a register, not hard-coded as enums

A `VatTariff` register MUST be declared and seeded from
`lib/Settings/seeds/btw-tariffs-2026.json`. Each tariff record
carries `code` (e.g. `21pct`, `9pct`, `0pct`, `vrij`, `verlegd`),
`rate` (decimal — `0.21`, `0.09`, `0`, `0`, `0`), `description`,
`category` (`standaard`, `verlaagd`, `nul`, `vrijgesteld`,
`verleggingsregeling`), `effectiveFrom`, `effectiveTo` (nullable),
and the RGS account hints under `defaultAccounts`.

Schema.org annotation for `VatTariff`: `schema:PriceSpecification` (a tariff is a structured rate specification applied to monetary amounts).

Per ADR-031, rates are NOT baked as schema enums — they evolve
with statute (the 9% category was 6% before 2019; a future
`13pct` is plausible). Per-administration override is not allowed
(rates are statutory); operators MAY however add tariffs the seed
doesn't include (e.g. new EU-imposed rates).

#### Scenario: The seed file parses and validates
<!-- @e2e exclude partly covered by tests/Unit/Service/VatBtwFilingFragmentTest.php::testSeedObjectsResolveToFragmentSchemas and ::testSeedVatLinesAreInternallyConsistent, and by tests/Unit/Service/VatReturnBoxRegisterTest.php::testTheTariffSeederSeedsEveryTariffWithItsBoxOnce (phpunit) — the seed objects resolve to declared schemas and the tariff seeder writes every tariff with its box once. Neither validates the tariff seed file itself against the VatTariff schema -->

- **GIVEN** `btw-tariffs-2026.json`
- **WHEN** parsed as JSON
- **THEN** every record MUST validate against the `VatTariff` schema
  AND the file MUST contain at minimum the codes `21pct`, `9pct`,
  `0pct`, `vrij`, `verlegd`.

#### Scenario: An operator-added tariff coexists with seeded ones

- **GIVEN** an operator adds a new tariff `12pct` with
  `effectiveFrom: "2027-01-01"`
- **WHEN** a BTW return for Q1 2027 is computed
- **THEN** the rate MUST be available for selection on GL postings;
  re-running the repair step MUST NOT delete the operator-added record.
<!-- @e2e exclude covered by tests/Unit/Service/Tax/OperatorVatTariffTest.php::testAnOperatorAddedTariffCoexistsWithTheSeededOnes (phpunit) — re-running the BTW seed over a store with an operator 12pct tariff from 2027-01-01 seeds nothing and keeps it, and the resolver gives 12 % for 12pct and 21 % for high on 2027-02-15 -->

### Requirement: REQ-VBTW-004 — The BTW journal SHALL be derived from period-filtered GL aggregations

The VAT return SHALL be prepared from the posted `GLLine` records dated
within the return's period, summed per VAT return box and per amount kind
(base or VAT) exactly as they were booked, for output tax and input tax
alike. Each posted line with a VAT tariff SHALL carry the return box of its
tariff and its amount kind, set when it was posted. Preparing a return SHALL
store the result on the return as one declaration per box and one line per
contributing ledger line, and that stored snapshot SHALL be the only source
the return page, the return file and the correction check read. No path
MUST derive a return from sales or purchase invoices, and VAT MUST NOT be
recalculated from a rate when preparing a return.

The mapping from tariff to box is the tariff's `section` in the
`VatTariff` register; an operator-added tariff carries its own.

#### Scenario: A quarterly return aggregates the period's postings

- GIVEN Bakkerij De Korenbloem posted in Q3 2026 sales of EUR 10,000 at the low tariff with EUR 900 VAT, and purchases of EUR 4,000 at the high tariff with EUR 840 input VAT and EUR 2,000 at the low tariff with EUR 180 input VAT
- WHEN the bookkeeper presses Prepare return for Q3 2026 on the VAT returns page
- THEN box 1b shows EUR 10,000 and EUR 900, box 5b shows EUR 1,020, and the amount payable is EUR -120
- AND the generated return file shows the same figures

@e2e exclude covered by tests/Unit/Reporting/VatReturnReportGeneratorTest.php::testTheFileShowsThePreparedReturnPerBox (phpunit)

#### Scenario: A correction return references the prior period
<!-- @e2e exclude covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testALateSaleShowsItsDeltaInItsBox (phpunit) — a EUR 500 sale at the high tariff posted into Q1 after filing gives a correction pointing at the filed return, with the filed VAT 3150 and the current VAT 3255 in its snapshots, a delta of EUR 105 VAT in box 1a, and the filed declaration rows left unchanged -->

- GIVEN a Q1 return was filed and a EUR 500 sale at the high tariff was posted into Q1 afterwards
- WHEN the controller creates a correction that points at the filed Q1 return
- THEN the correction reads the ledger as it stands now and shows a delta of EUR 500 base and EUR 105 VAT in box 1a against the stored snapshot

### Requirement: REQ-VBTW-005 — The `VatReturn` lifecycle SHALL be declarative per ADR-031

The schema MUST declare an `x-openregister-lifecycle` block with the
following states and transitions:

- `draft` — operator is composing; aggregations recompute on each save
- `submitted` — handed to Digipoort/SBR; aggregations frozen
- `accepted` — Belastingdienst ack received via the
  `digipoort-sbr` OpenConnector source
- `rejected` — Belastingdienst nack received; operator must amend
  or supplete
- `corrected` — superseded by a later return (`correctionOf` FK)

Transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `submitted` | operator action | approval-workflow `requires` (per REQ-VBTW-006) + balance precondition (`payableOrRefund` equals the rubriek arithmetic) |
| `submitted` | `accepted` | event from OpenConnector source `digipoort-sbr` | none |
| `submitted` | `rejected` | event from OpenConnector source `digipoort-sbr` | none |
| `rejected` | `draft` | operator action | none |
| `accepted` | `corrected` | operator action via creating a new `VatReturn` with `correctionOf` set | none |

Per ADR-031 anti-pattern list, shillinq MUST NOT author a
`VatReturnService::transition*` method. The lifecycle is the only
state machine.

#### Scenario: A draft transitions to submitted on operator action
<!-- @e2e exclude partly covered by tests/Unit/Service/VATReturnServiceTest.php::testSubmitReturnRunsTheSubmitTransition and ::testSubmitReturnRejectsNonDraft (phpunit) — the service runs the lifecycle `submit` transition on a draft and refuses any other state. The assertions do not read `submittedAt` or a matching total -->

- **GIVEN** a draft return whose `payableOrRefund` matches the
  rubriek arithmetic and the approval gate has passed
- **WHEN** the operator triggers `submit`
- **THEN** the state MUST transition to `submitted`, `submittedAt`
  MUST be set, the audit trail MUST record the transition, AND the
  SBR submission workflow MUST be dispatched.

#### Scenario: A direct write to `state: "accepted"` is rejected
<!-- @e2e exclude partly covered by tests/e2e/vat-return-lifecycle-guards.spec.ts (Playwright, API level) — its header says a draft return cannot be written straight into `submitted`, `verified` or `filed`. Spec drift: the lifecycle has no `accepted` state, so the scenario names a state that does not exist; its text should say `filed` -->

- **GIVEN** any actor (operator, integration, API client)
- **WHEN** they attempt to save a return with `state: "accepted"`
  via the generic OR API without going through the lifecycle
- **THEN** the save MUST fail with a "lifecycle transition required"
  error.

### Requirement: REQ-VBTW-006 — Submission gates SHALL consume OR's approval-workflow extension per ADR-022

The `draft → submitted` transition MUST declare
`x-openregister-lifecycle.requires.approval-workflow` with a policy
reference. The policy MAY route to a single approver (controller) or
to multiple approvers depending on administration policy. shillinq
MUST NOT author a custom approval table, queue, or notification
service — this is the ADR-022 anti-pattern.

The amount a return's `approvalThreshold` is judged on, and the amount an
approval records as `approvedAmount`, MUST be the payable amount the server
recomputes from the booked ledger lines of the return's administration and
period, never the `amount` an operator wrote. When that amount cannot be
computed, the submission and the approval MUST be refused.

#### Scenario: Submission without approval fails
@e2e exclude covered in part by tests/Unit/Guard/VatSubmissionGuardTest.php::testSubmitDeniedAboveThreshold and ::testSubmitDeniedWhenAmountChangedAfterApproval (phpunit: a return over the approval threshold may not submit without an approval for that amount). Not covered: the "approval required" error text, which is OpenRegister's approval engine.

- **GIVEN** a draft return whose administration policy requires
  approval
- **WHEN** the operator triggers `submit` before the controller has
  approved
- **THEN** the transition MUST fail with an "approval required"
  error surfaced by OR's approval-workflow engine.

#### Scenario: After approval, submission succeeds
@e2e exclude covered in part by tests/Unit/Guard/VatSubmissionGuardTest.php::testSubmitAllowedAboveThresholdWhenApprovedForThisAmount and ::testAReturnApprovedForTheComputedAmountSubmits (phpunit: an approved return submits). Not covered: the audit trail lines for the approval and the submission.

- **GIVEN** the controller has approved the return via OR's
  approval-workflow UI
- **WHEN** the operator (or the workflow auto-trigger) triggers
  `submit`
- **THEN** the transition MUST succeed AND the audit trail MUST
  record both the approval event and the submission event.

#### Scenario: A lowered amount does not skip the approval
@e2e exclude covered by tests/Unit/Guard/VatSubmissionGuardTest.php::testALoweredWrittenAmountDoesNotSkipTheApproval (phpunit): a return whose ledger computes 8000, written as 4000 with threshold 5000, is refused until a controller approves it

@e2e exclude covered by tests/Unit/Guard/VatSubmissionGuardTest.php::testALoweredWrittenAmountDoesNotSkipTheApproval (phpunit): a draft written at 4000 over a ledger of 8000 with threshold 5000 is refused, and testAReturnApprovedForTheComputedAmountSubmits shows the approval for 8000 lets it through

- **GIVEN** a VatReturn whose ledger lines total 8000, with `approvalThreshold` 5000
- **AND** the operator wrote `amount` 4000
- **WHEN** the operator submits it
- **THEN** the submission MUST be refused until a controller approves the return for 8000

#### Scenario: The computed amount is what an approval records
@e2e exclude covered by tests/Unit/Guard/SubmissionApprovalListenerTest.php::testApprovingRecordsTheLedgerAmountNotTheWrittenOne (phpunit): approving that return records `approvedAmount` 8000, the computed amount, not the written 4000

- **GIVEN** a controller approves that return
- **THEN** `approvedAmount` MUST be the computed 8000, not the written amount
<!-- @e2e exclude covered by tests/Unit/Guard/SubmissionApprovalListenerTest.php::testApprovingRecordsTheLedgerAmountNotTheWrittenOne (phpunit) — approving a return written as 4000 whose ledger computes 8000 stamps approvedAmount 8000 -->

### Requirement: REQ-VBTW-007 — The system SHALL provide ICP-opgaaf for intracommunautaire prestaties as a separate `IcpStatement` register

EU intracommunautaire prestaties MUST be filed quarterly via
ICP-opgaaf. T3 ships an `IcpStatement` schema with:

Schema.org annotation for `IcpStatement`: `schema:Invoice` (a periodic statutory statement of intra-EU supply totals — same Invoice-as-statement framing as `VatReturn`).

| Field | Type | Required | Purpose |
|---|---|---|---|
| `administrationId` | string | Yes | FK to administration |
| `periodStart` / `periodEnd` | date | Yes | Quarterly period |
| `lines` | array | Yes | One line per EU customer per period — `vatNumber` (EU-VAT), `countryCode` (ISO 3166-1 alpha-2), `omzet` (number), `type` enum (`goederen`, `diensten`, `driehoekshandel`) |
| `state` | enum | Yes | Same lifecycle as `VatReturn` (`draft`, `submitted`, `accepted`, `rejected`, `corrected`) |
| `submittedAt`, `acceptedAt`, `digipoortMessageId`, `correctionOf` | (same) | | |

The line aggregation MUST be derived from `Invoice` (T2 AR sub-ledger)
filtered by EU customers, per ADR-031 aggregation pattern. No
`IcpService`.

Statutory basis: Wet OB 1968 art. 37a (opgaaf intracommunautaire
prestaties).

#### Scenario: An ICP statement aggregates EU customers automatically
@e2e exclude covered by tests/Unit/Service/Icp/IcpStatementPreparerTest.php::testPreparingTheThirdQuarterWritesTwoLinesAndReconciles (phpunit): preparing 2026-Q3 writes one draft statement with one line per buyer, a Belgian and a German customer, each with the summed net amount of its invoices

- **GIVEN** the AR sub-ledger (T2) contains invoices to a Belgian
  customer (`vatNumber: "BE0123456789"`) and a German customer
  (`vatNumber: "DE123456789"`) for Q1
- **WHEN** an `IcpStatement` for Q1 is generated
- **THEN** `lines` MUST contain at minimum two records, one per
  customer, with `omzet` equal to the sum of invoices' net amounts
  in the period.

#### Scenario: A domestic invoice does not appear in ICP
@e2e exclude covered in part by tests/Unit/Service/Icp/IcpInvoiceSuppliesTest.php::testDraftsDomesticReverseChargeAndStandardInvoicesAreLeftOut (phpunit): an invoice on the standard rate or under the reverse charge is not an intra-community supply and gives no line; the decision follows the invoice's VAT category, not the buyer's `NL` VAT number prefix, which is not asserted

- **GIVEN** an invoice to a Dutch customer (`vatNumber: "NL...B01"`)
- **WHEN** the same Q1 ICP statement is generated
- **THEN** the Dutch customer MUST NOT appear in `lines`.

### Requirement: REQ-VBTW-008 — Verleggingsregeling (reverse-charge) handling SHALL be a tariff category, not a separate code path

Reverse-charge transactions (verleggingsregeling) MUST be modelled
as a `VatTariff` with `category: "verleggingsregeling"` and `rate: 0`.
GL postings with this tariff MUST appear in rubriek 2a (binnenland)
or 4a/4b (buitenland EU/non-EU) of the BTW return automatically via
the standard aggregation. No separate `ReverseChargeService`.

#### Scenario: A reverse-charge invoice posts to the right rubriek
<!-- @e2e exclude partly covered by tests/Unit/Service/VATReturnServiceTest.php::testAReverseChargedPurchaseDeclaresItsBaseInTheBoxOfItsTariff (phpunit) — a reverse-charged purchase declares its base in the box of its tariff. The test does not name rubriek 4b or a non-EU subcontractor -->

- **GIVEN** an AP invoice from a non-EU subcontractor with
  `vatTariff: "verlegd-nietEU"` (a seeded variant)
- **WHEN** the BTW return aggregation runs for that period
- **THEN** the net amount MUST appear in rubriek 4b (`Leveringen/diensten
  uit landen buiten de EU`) and the same amount MUST appear as
  `inputVat` in rubriek 5b — the net effect on
  `payableOrRefund` is zero per Belastingdienst rules.

### Requirement: REQ-VBTW-009 — Suppletie-aangifte SHALL be modelled as `VatCorrection` with mandatory link to the original return

A `VatCorrection` register MUST be declared for material corrections
(suppletie) where a previously-submitted return needs amendment.
Fields:

Schema.org annotation for `VatCorrection`: `schema:Invoice` (a corrective statutory statement; carries the same Invoice-as-statement framing as the original `VatReturn` it supersedes).

| Field | Type | Required | Purpose |
|---|---|---|---|
| `administrationId` | string | Yes | |
| `originalVatReturnId` | string | Yes | FK to the `VatReturn` being corrected |
| `correctionAmount` | number | Yes | Delta (positive = additional payable, negative = additional refund) |
| `reason` | string | Yes | Operator-authored explanation |
| `state` | enum | Yes | `draft`, `submitted`, `accepted`, `rejected` |
| `submittedAt`, `acceptedAt`, `digipoortMessageId`, `attachmentUri` | (same as `VatReturn`) | | |

The suppletie threshold (€1.000 — corrections below this MAY be
absorbed in the next regular return) is seeded in
`btw-tariffs-2026.json`'s `_meta.suppletieThreshold` field. The
operator-facing UI MUST surface the threshold; the lifecycle MUST
NOT auto-decide whether a correction is suppletie-eligible (that's
an accountant judgment).

Statutory basis: Wet OB 1968 art. 14a + Uitvoeringsbesluit OB 1968
art. 24c.

#### Scenario: A material correction creates a `VatCorrection`

- **GIVEN** an accepted Q1 return contained an underreported
  input VAT (`inputVat`) of €1.500
- **WHEN** the operator creates a `VatCorrection` referencing the
  Q1 return with `correctionAmount: -1500`
- **THEN** the save MUST succeed AND the `VatCorrection` lifecycle
  MUST be reachable for `submit` like a regular `VatReturn`.
<!-- @e2e exclude covered by tests/Unit/Service/VatCorrectionRegisterSchemaTest.php::testACorrectionOfTheQ1ReturnIsSaved, ::testACorrectionWithoutItsReturnIsRefused and ::testACorrectionIsSubmittedLikeAReturn (phpunit) — a -1500 correction of the Q1 return passes the merged VatCorrection schema, one without its return is refused, and it starts in draft with the same submit transition as a VatReturn -->

#### Scenario: Sub-threshold correction warning
@e2e exclude covered in part by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testScenarioBelowGrensCorrectionOfThreeHundredTwenty (phpunit: a correction under the threshold is not flagged as exceeding it and has no filing deadline, shown with EUR 320). Not covered: the warning text that suggests amending in the next return


- **GIVEN** an operator creates a `VatCorrection` with
  `correctionAmount: 500` (below the €1.000 suppletie threshold)
- **WHEN** the lifecycle precondition runs
- **THEN** the operator MUST see a warning suggesting they amend the
  next regular return instead; the operator MAY still proceed.

### Requirement: REQ-VBTW-010 — SBR/Digipoort submission SHALL be an OR `ScheduledWorkflow` consuming an OpenConnector source

The actual SBR/Digipoort submission MUST be expressed as an OR
`ScheduledWorkflow` (per ADR-031 §"Background jobs that orchestrate
external systems") consuming an OpenConnector source named
`digipoort-sbr`. shillinq MUST NOT author a PHP `DigipoortClient` or
`SbrSubmissionService` — that is the ADR-019 anti-pattern.

The workflow is declared in `shillinq_register.json` under the
`x-openregister-workflows` key (or the equivalent OR convention),
referencing the source by symbolic name. The OpenConnector source
registration lands in a separate change (`add-openconnector-nl-
overheid-sources`) and is not blocking for the spec but IS blocking
for the implementing cycle's first end-to-end test.

#### Scenario: Submission dispatches via OpenConnector

- **GIVEN** a `VatReturn` transitions `draft → submitted`
- **WHEN** the lifecycle's `onTransition` hook fires
- **THEN** a workflow MUST be dispatched targeting the
  `digipoort-sbr` source with the rendered SBR XML payload AND the
  shillinq code path MUST NOT contain a direct HTTP call to
  `digipoort.nl` or `belastingdienst.nl`.

#### Scenario: Reviewer scans for forbidden HTTP
<!-- @e2e exclude covered by tests/Unit/Scenario/SourceInvariantScenariosTest.php::testLibHasNoDirectHttpToTheTaxAuthorities (phpunit) — no code in lib/ calls `curl_init`, `Http::request` or `GuzzleHttp\Client`, and no string literal holds a digipoort.nl, logius.nl or belastingdienst.nl URL -->

- **GIVEN** the shillinq codebase post-implementation
- **WHEN** scanned for `curl_init`, `Http::request`, `GuzzleHttp\Client`,
  or hardcoded `digipoort.nl` / `logius.nl` / `belastingdienst.nl`
  URLs in `lib/`
- **THEN** no matches SHALL exist (the workflow is the only path).

### Requirement: REQ-VBTW-011 — BTW filing SHALL be reachable through the shillinq manifest navigation

`src/manifest.json` MUST declare a navigation entry `Belastingen >
BTW-aangiften` with a `type: index` page binding to `VatReturn`, a
`type: detail` page for individual returns, and secondary entries
for `ICP-opgaaf` (binding `IcpStatement`) and `BTW-correcties`
(binding `VatCorrection`). All MUST be rendered by the generic
`@conduction/nextcloud-vue` page renderers per ADR-024 Tier-4.

#### Scenario: The BTW index lists returns

- **GIVEN** the manifest declares the BTW pages
- **WHEN** a `vat-administrator` opens
  `/index.php/apps/shillinq/btw-aangiften`
- **THEN** the page MUST render via `CnIndexPage` showing the
  administration's returns with columns (periodEnd, state,
  payableOrRefund).

#### Scenario: Visibility predicate hides BTW for administrations not subject to BTW

- **GIVEN** an administration with `vatRegime: "kor"` (KOR opt-in
  per REQ-KOR-003) AND `state: "opted-in"`
- **WHEN** the operator opens the dashboard
- **THEN** the BTW menu entry MAY be hidden (or shown with a
  "vrijgesteld" badge) per the manifest's visibility predicate.

### Requirement: REQ-VBTW-012 — The audit trail and retention SHALL be consumed from OR's abstractions

Every `VatReturn`, `IcpStatement`, `VatCorrection`, and `VatTariff` operation MUST be audited via OR's audit-trail-immutable (per ADR-022) — shillinq MUST NOT write to a private audit table.

Retention MUST be declared via
`x-openregister-lifecycle.retention: { rule: "selectielijst:5.1.2" }`
referencing the seed rule for financial records (7 years per
Selectielijst Gemeenten 2020 + AWR art. 52 for non-municipal
administrations).

#### Scenario: A submitted return is queryable after 6 years

- **GIVEN** a return submitted in 2020
- **WHEN** queried in 2026 (within the 7-year retention)
- **THEN** the record MUST be returned with its full audit trail
  intact.

#### Scenario: A return past retention is archived per OR's lifecycle

- **GIVEN** a return submitted in 2017 (past 7 years in 2026)
- **WHEN** OR's retention engine sweeps
- **THEN** the record MUST be archived (or anonymised, depending on
  the rule's disposition) per the Selectielijst rule, AND the audit
  trail's immutable hash chain MUST remain verifiable.

### Requirement: REQ-VBTW-013 — The system SHALL detect drift between a filed `VATReturn` and its underlying GL ledger

`VatSuppletieDetectionService::detect()` MUST accept a filed (submitted or
later) `VATReturn` id, recompute the same GL-derived per-rubriek grouping
`VATReturnService::deriveVATLines()` produces (grouped by `type` × `taxRate`)
**without persisting it**, and diff it bucket-by-bucket against the
`VATDeclaration` rows already persisted for that return (the as-filed
snapshot, stable because nothing re-derives them outside an explicit
`rebase`). The method MUST create a `VatCorrection` in `draft` state
carrying both the filed snapshot and the current snapshot, and MUST NOT
mutate the original `VATReturn`, its `VATDeclaration`s, or its `VATLine`s.
When the two snapshots are identical (no drift), `detect()` MUST return
without creating a `VatCorrection`.

#### Scenario: Drift is detected after a late-posted GL transaction
<!-- @e2e exclude covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testALateSaleShowsItsDeltaInItsBox and ::testDetectedCorrectionRecordGolden (phpunit) — a sale posted after filing makes `detect()` return a draft correction naming the filed return, with the drift in its snapshots; the record is checked field by field -->

- **GIVEN** a `VATReturn` submitted for Q1-2026 with a persisted
  `VATDeclaration` of `21% collected: €3.150,00`
- **AND** a new `GLTransaction` posted after submission adds €500,00 of
  taxable revenue at 21% within the Q1-2026 date range on a
  `vatApplicable` account
- **WHEN** `VatSuppletieDetectionService::detect()` runs for that return
- **THEN** a `VatCorrection` MUST be created in `draft` state with
  `filedSnapshot` containing the original €3.150,00 bucket and
  `currentSnapshot` containing the recomputed €3.255,00 bucket (21% of the
  extra €500,00 = €105,00 collected VAT added)
- **AND** the original `VATReturn`'s `VATDeclaration` rows MUST remain
  unchanged.

#### Scenario: No drift produces no correction
<!-- @e2e exclude covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testDetectReturnsNullWhenNoDrift (phpunit) — a filed return whose ledger has not changed gives no correction and writes no VatCorrection record -->

- **GIVEN** a filed `VATReturn` whose GL data has not changed since filing
- **WHEN** `detect()` runs
- **THEN** no `VatCorrection` MUST be created.

### Requirement: REQ-VBTW-014 — The system SHALL compile per-rubriek deltas, decide suppletie-eligibility against the €1.000 grens, and stage a GL correction posting

`VatSuppletieDetectionService::prepare()` MUST take a `detected` (draft,
`preparedAt` null) `VatCorrection`, compute `rubriekDeltas` (one entry per
`type:taxRate` bucket with a non-zero difference between filed and current
snapshots), sum them into a net `correctionAmount`/`adjustmentAmount`, set
`thresholdExceeded` to `true` when `abs(correctionAmount) >= 1000` (the
statutory suppletie grens — see Notes) and `false` otherwise, stamp a
`filingDeadline` of `preparedAt + 8 weeks` (per the Belastingdienst's
discovery-to-filing obligation), and create a companion `draft`
`GLTransaction` with one balanced `GLLine` per non-zero rubriek delta
against the account originally used for that bucket, offset by a clearing
account. The method MUST NOT auto-post the `GLTransaction` and MUST NOT
auto-transition the `VatCorrection` past `draft` — the operator decides
whether and when to file, per REQ-VBTW-009's existing non-auto-decide rule.

#### Scenario: Above-grens correction is flagged threshold-exceeded with an 8-week deadline
<!-- @e2e exclude covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testScenarioAboveGrensCorrectionOfOneThousandFourHundredFifty and ::testPrepareFlagsAboveGrensWithDeadlineAndPosting (phpunit) — a delta of EUR 1,450 is flagged `thresholdExceeded`, gets a deadline 56 days after `preparedAt`, and a draft GL posting whose lines sum to EUR 1,450 a side -->

- **GIVEN** a `detected` `VatCorrection` whose recomputed delta nets to
  €1.450,00 additional payable
- **WHEN** `prepare()` runs
- **THEN** `thresholdExceeded` MUST be `true`
- **AND** `filingDeadline` MUST be set to 8 weeks after `preparedAt`
- **AND** a `draft` `GLTransaction` MUST exist with balanced `GLLine`s
  summing to €1.450,00.

#### Scenario: Below-grens correction is flagged as next-return-eligible
<!-- @e2e exclude covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testScenarioBelowGrensCorrectionOfThreeHundredTwenty and ::testPrepareFlagsBelowGrensWithoutDeadline (phpunit) — a delta of EUR 320 is not flagged `thresholdExceeded` and gets no filing deadline, while the correction is still compiled -->

- **GIVEN** a `detected` `VatCorrection` whose recomputed delta nets to
  €320,00
- **WHEN** `prepare()` runs
- **THEN** `thresholdExceeded` MUST be `false`
- **AND** the `VatCorrection` MUST still be fully compiled (deltas, GL
  posting) so the operator can choose to file anyway or fold it into the
  next return.

#### Scenario: The audit trail preserves the original filed figures
<!-- @e2e exclude partly covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testALateSaleShowsItsDeltaInItsBox (phpunit) — the correction's `filedSnapshot` keeps the filed VAT (3150) while its `currentSnapshot` holds the recomputed one (3255), and the filed declaration rows stay unchanged. The scenario's auditor view is not tested -->

- **GIVEN** a `VatCorrection` compiled from a `VATReturn` originally filed
  with `totalVATCollected: €3.150,00`
- **WHEN** an auditor inspects the `VatCorrection`
- **THEN** `filedSnapshot` MUST reproduce the exact figures that were true
  at filing time, independent of any later GL changes
- **AND** the `VatCorrection` object itself MUST be covered by OR's
  immutable audit-trail (already satisfied by
  `add-shillinq-audit-trail.json`'s `x-openregister-audit-trail.enabled`
  flag per REQ-VBTW-012 — confirmed, not modified, by this change).

### Requirement: Checks run on the VAT return and block filing when they fail (REQ-TVRB-001)

A VAT return SHALL have a checks tab that runs, and shows as passed or
failed with a message, at least these checks: every VAT line has a box;
posted VAT equals base times rate per line within one cent; the period
movement of the VAT accounts equals the return totals; no draft or
unposted document is dated in the period; the previous period's return is
filed; reverse-charge VAT appears both owed and deductible. Submitting the
return MUST be refused while a check marked blocking fails, and the
refusal SHALL name the failing check.

#### Scenario: A controller sees why the return cannot be filed yet

- GIVEN a Q3 2026 return and a posted purchase line with input VAT but no tariff
- WHEN the controller opens the checks tab
- THEN the check every VAT line has a box shows failed and names the transaction
- AND pressing Submit is refused with that check's name

#### Scenario: A clean return passes
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/VatReturnChecksGuardTest.php::testACleanReturnOrAWarningOnlyMaySubmit (phpunit) — a return with no failing check may submit, and a warning does not block it. The submitted state follows only with a configured SBR connection, which tests/e2e/vat-return-submit-without-connection.spec.ts shows is absent by default -->

- GIVEN a Q3 2026 return with all checks passed
- WHEN the controller presses Submit
- THEN the return shows state submitted

### Requirement: Corrections are grouped by a broken fiscal year (REQ-TVRB-002)

For an administration whose fiscal year is not the calendar year, the VAT
corrections page SHALL group returns and corrections by fiscal year, and a
"Check fiscal year" action SHALL run the correction check for every
accepted return in that fiscal year and total the deltas. The threshold
for correcting in a regular return instead of a separate correction SHALL
apply to that fiscal-year total.

#### Scenario: A foundation checks its 2025/2026 fiscal year
<!-- @e2e exclude partly covered by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testCheckingABrokenFiscalYearTotalsTheCorrectionsOfItsReturns, ::testInABrokenFiscalYearTheGrensAppliesToTheYearsTotal and ::testACalendarFiscalYearIsRefused (phpunit) — a broken fiscal year totals the corrections of its returns, the threshold applies to that total, and a calendar year is refused. The corrections page is not tested -->

- GIVEN Stichting Voorbeeld with a fiscal year from 1 July 2025 to 30 June 2026 and accepted returns for Q3 2025 to Q2 2026
- WHEN the controller runs Check fiscal year 2025/2026 on the corrections page
- THEN the page shows one group for 2025/2026 with the deltas of its four returns and their total
- AND whether the total is above the threshold

### Requirement: A VAT fiscal unity files one return (REQ-TVRB-003)

Shillinq SHALL keep a VAT fiscal unity of a representative administration,
member administrations, the unity's VAT number and its dates. Preparing a
return for the representative administration in a period the unity covers
SHALL include the posted lines of every member and show a subtotal per
member, and the return file SHALL carry the unity's VAT number. Preparing a
return for a member administration in such a period MUST be refused and
name the unity.

#### Scenario: A holding files for two subsidiaries
<!-- @e2e exclude partly covered by tests/Unit/Service/VATReturnServiceTest.php::testTheRepresentativesReturnIncludesEveryMemberWithASubtotalEach and ::testAMemberCannotPrepareItsOwnReturnWhileTheUnityRuns (phpunit) — the representative's return includes every member with a subtotal each and one total, and a member cannot prepare its own return while the unity runs. The return page is not tested -->

- GIVEN a VAT fiscal unity of Holding Voorbeeld B.V. with Voorbeeld Bouw B.V. and Voorbeeld Installatie B.V. from 2026-01-01
- WHEN the bookkeeper of the holding prepares the Q3 2026 return
- THEN the return shows subtotals for the holding and both members and one total
- AND preparing a Q3 2026 return in Voorbeeld Bouw B.V. is refused naming the unity

### Requirement: The VAT position of the open period is shown per box (REQ-VPS-001)

The VAT reports page SHALL show, for the open period, the base and VAT per
return box from the posted lines so far and the amount payable or
refundable, SHALL list the lines behind a box, and SHALL give for a closed
period the same figures as its prepared return.

#### Scenario: A bookkeeper checks the position mid-quarter

- GIVEN posted sales in Q4 2026 so far of EUR 20,000 at 21% and purchases with EUR 1,500 input VAT
- WHEN the bookkeeper opens the VAT reports page for 2026-Q4
- THEN box 1a shows base EUR 20,000 and VAT EUR 4,200
- AND box 5b shows EUR 1,500 and the payable amount shows EUR 2,700

#### Scenario: The lines behind a box

- GIVEN the same position
- WHEN the bookkeeper clicks box 1a
- THEN the posted lines that make up EUR 4,200 are listed with their entries

### Requirement: A filed period is corrected with a supplementary return (REQ-VPS-002)

The app SHALL let a user check a filed return for drift against the books,
SHALL let a user prepare a supplementary return from a detected correction
with the per-box differences, and SHALL file it or offer it for download.

#### Scenario: A late purchase invoice for a filed quarter
@e2e exclude covered in part by tests/Unit/Service/VatSuppletieDetectionServiceTest.php::testLateInputVatLowersTheCorrection (phpunit: input VAT posted after filing gives a negative correction in box 5b). Not covered: the "Check for corrections" button on the return and the figure of EUR 1,800


- GIVEN the Q2 2026 return was filed and a purchase invoice dated June with EUR 1,800 input VAT was posted afterwards
- WHEN the bookkeeper chooses "Check for corrections" on the Q2 return
- THEN a correction shows on the corrections page with box 5b EUR 1,800
- AND "Prepare supplementary return" shows it above the EUR 1,000 threshold with the correction posting staged

### Requirement: Drift is looked for after a period close (REQ-VPS-003)

The app SHALL check the filed returns of the fiscal year for drift when a
period of that year is closed.

#### Scenario: Closing September finds a Q2 drift

- GIVEN the late June invoice above
- WHEN the bookkeeper closes September 2026
- THEN the corrections page lists the Q2 correction without anyone running a check

### Requirement: REQ-VAT-001 — The system SHALL create and register a VAT return for a specific fiscal period and regime

A `BtwAangifte` (the archived change's `VATReturn`, register fragment
`lib/Settings/register.d/bookkeeping-vat-btw-filing.json`) MUST be created
through `POST /api/vat-returns` (`VATReturnService::createReturn`) for one
administration, a period unit (`period`: `quarter`, `month` or `year`),
`periodYear`, `periodNumber`, `startDate`, `endDate` and a `regime`. A new
return MUST start in `statusCode: draft`.

#### Scenario: A Q1 return is registered as a draft

- GIVEN an administration filing quarterly
- WHEN the bookkeeper creates a return for quarter 1 of 2026 with regime `standard`
- THEN a `BtwAangifte` is stored with `period: quarter`, `periodYear: 2026`, `periodNumber: 1` and `statusCode: draft`

### Requirement: REQ-VAT-003 — The system SHALL track VAT at multiple rates (21%, 9%, 0%) and reverse-charge scenarios in one return

A return MUST group its derived `VATLine` rows into `VATDeclaration`
records, one per return box, each carrying a `type` (`collected`, `paid`
or `reverse-charge`) and a `taxRate`. Lines at 21%, 9% and 0% and
reverse-charge lines MUST be able to sit in the same return.

#### Scenario: One return holds every rate

- GIVEN a quarter with sales at 21% and 9%, a zero-rated export and an intra-EU purchase
- WHEN the return's lines are derived
- THEN the return has declarations of type `collected` for each rate and one of type `reverse-charge`

### Requirement: REQ-VAT-004 — The system SHALL support VAT regime selection (standard, reduced rates, KOR small-business exemption, reverse-charge)

`BtwAangifte.regime` MUST be one of `standard`, `kor` or
`reverse-charge`. A `kor` return (kleineondernemersregeling) MUST be
written with zero totals and no VAT lines (`VATReturnService::deriveVATLines`
short-circuits it); the reduced rates are tariffs within the `standard`
regime.

#### Scenario: A KOR return has zero totals
@e2e exclude covered by tests/Unit/Service/VATReturnServiceTest.php::testAKorDerivationWritesZeroTotalsOntoTheReturn and ::testDeriveVATLinesKorRegimeZeroes (phpunit: a `kor` derivation writes zero totals onto the return and no line)


- GIVEN a return with regime `kor`
- WHEN its lines are derived
- THEN `totalVATCollected`, `totalVATPaid` and `vatBalance` are 0 and no `VATLine` is written

### Requirement: REQ-VAT-005 — The system SHALL manage VAT return state transitions through draft → submitted → verified → filed

`BtwAangifte` MUST declare the `x-openregister-lifecycle` on `statusCode`
with the states `draft`, `submitted`, `verified` and `filed` and the
transitions `submit` (draft to submitted, guarded by
`VatReturnChecksGuard::canSubmit`), `verify` (submitted to verified),
`file` (verified to filed) and `rebase` (submitted to draft). Submission
MUST go through OpenRegister's transition engine: only a draft return with
non-negative totals is submitted, and a direct write of
`statusCode: submitted` is refused.

#### Scenario: A submitted return is verified and filed

- GIVEN a submitted return
- WHEN the authority's receipt and final acceptance are recorded
- THEN the return moves to `verified` and then to `filed`

#### Scenario: Only a draft can be submitted
@e2e exclude covered in part by tests/Unit/Service/VATReturnServiceTest.php::testSubmitReturnRejectsNonDraft (phpunit: the service refuses to submit a return that is not a draft). Not covered: the HTTP route and its response code


- GIVEN a return in `verified`
- WHEN `POST /api/vat-returns/{returnId}/submit` is called
- THEN the request is refused because only draft returns can be submitted

### Requirement: REQ-VAT-006 — The system SHALL calculate the VAT balance (refund vs. payment) for a return

The return MUST carry `totalVATCollected`, `totalVATPaid`,
`totalTaxableAmount` and `vatBalance`, rolled up from its `VATLine` rows:
collected lines sum to `totalVATCollected`, paid and reverse-charge lines
to `totalVATPaid`, and `vatBalance = totalVATPaid - totalVATCollected`
(negative: payment due; positive: refund).

#### Scenario: Collected VAT exceeds paid VAT
@e2e exclude covered by tests/Unit/Service/VATReturnServiceTest.php::testCollectedVatAboveVatPaidGivesAnAmountToPay (phpunit: EUR 2,100 of VAT collected and EUR 600 paid give a vatBalance of -1,500)

- GIVEN a return with 2,100.00 VAT collected and 600.00 VAT paid
- WHEN the totals are rolled up
- THEN `vatBalance` is -1,500.00, an amount to pay

### Requirement: REQ-VAT-007 — The system SHALL provide a VAT report dashboard showing VAT by period, regime and balance status

The manifest MUST declare the `VATReturns` index (`/vat-returns`) with the
columns return number, period, period year, period number, regime,
VAT collected, VAT paid, balance and status, and a `VATReports` dashboard
(`/vat-reports`), both from the fragment
`src/manifest.d/bookkeeping-vat-btw-filing.json`.

#### Scenario: The bookkeeper compares periods

- GIVEN returns for Q1 and Q2 2026
- WHEN the bookkeeper opens the BTW return list
- THEN each row shows its period, regime, collected and paid VAT, balance and status

### Requirement: REQ-VAT-008 — The system SHALL prevent modification of VAT returns after submission (rebase required to edit)

Editing a return (`PUT /api/vat-returns/{returnId}`) MUST be refused with
409 unless the return is in `draft`. To change a submitted return the
bookkeeper MUST rebase it (`POST /api/vat-returns/{returnId}/rebase`,
`VATReturnService::rebaseReturn`): only a submitted return can be rebased;
rebasing sets it back to draft, clears `submissionDate`,
`verificationDate` and `filingReference`, deletes its `VATDeclaration`
and `VATLine` rows and derives them again from the books.

#### Scenario: Editing a submitted return needs a rebase

- GIVEN a submitted return
- WHEN the bookkeeper saves changed notes on it
- THEN the save is refused with 409 "Only draft returns can be edited; rebase first"
- WHEN the bookkeeper rebases the return
- THEN it is a draft again with freshly derived lines and no submission date

### Requirement: REQ-VAT-010 — The system SHALL track reverse-charge VAT (intra-EU purchases, imports, cross-border services) separately

Reverse-charge lines MUST be stored as `VATLine` rows of type
`reverse-charge` (with `reverseChargeApplicable`), grouped in their own
`VATDeclaration` of that type, and counted in `totalVATPaid` with the
operator-liable sign convention, so they never mix into collected VAT.

#### Scenario: An intra-EU purchase is reverse-charged
@e2e exclude covered in part by tests/Unit/Service/VATReturnServiceTest.php::testAReverseChargedPurchaseDeclaresItsBaseInTheBoxOfItsTariff (phpunit: an intra-EU acquisition declares its base in box 4b and the same VAT in 5b, and its VAT lines say reverse charge). Not covered: the purchase of services from a German supplier as the spec words it, nor a declaration of type `reverse-charge`


- GIVEN a purchase of services from a German supplier booked in the quarter
- WHEN the return's lines are derived
- THEN the purchase appears as a `reverse-charge` line in a `reverse-charge` declaration

### Requirement: REQ-VAT-011 — The system SHALL use aggregation queries to derive return totals reliably

`BtwAangifte` MUST declare the `totalsByReturn` aggregation and
`VATDeclaration` the `linesByDeclaration` aggregation
(`x-openregister-aggregations`), describing the sums that
`VATReturnService` composes when it rolls the totals up.

#### Scenario: Declaration totals match their lines

- GIVEN a declaration with three lines of 21.00, 42.00 and 63.00 VAT
- WHEN its totals are computed
- THEN `totalVATAmount` is 126.00 and `lineCount` is 3

### Requirement: REQ-VAT-012 — The system SHALL provide manifest navigation entries for VAT Returns list, detail and Reports dashboard

The fragment `src/manifest.d/bookkeeping-vat-btw-filing.json` MUST
declare the menu entries "BTW return" (`VATReturns`) and "BTW report"
(`VATReports`) and the pages `VATReturns` (index), `VATReturnDetail`
(detail, `/vat-returns/:id`, listing the return's declarations and lines)
and `VATReports` (dashboard), merged into `src/manifest.d.shell.json`.

#### Scenario: From list to detail

- GIVEN a return in the list
- WHEN the bookkeeper opens it
- THEN the detail page shows its declarations and VAT lines

## Notes

- **€1.000 threshold, verified 2026-07-13 via WebSearch against
  belastingdienst.nl** (not from training-data memory): "Hebt u bij uw
  btw-aangifte een bedrag van maximaal €1000 te veel of te weinig ingevuld?
  Geef dit dan aan in uw eerstvolgende btw-aangifte." Source:
  https://www.belastingdienst.nl/wps/wcm/connect/bldcontentnl/belastingdienst/zakelijk/btw/btw_aangifte_doen_en_betalen/aangifte_corrigeren/
  — corrections at or above €1.000 require the formal suppletie form and,
  per the Belastingdienst's 1 January 2025 update, must be filed within
  8 weeks of discovery or risk a "vergrijpboete" (up to 100% of the
  underpaid amount).
- This delta bridges a pre-existing dual-schema situation
  (`VATReturn`/all-caps vs. `VatReturn`/mixed-case) documented in
  `design.md`; `originalVatReturnId` on the compiled `VatCorrection`
  points at the all-caps `VATReturn.id` because that is the only schema
  with real, computed per-rubriek data today.
- Status lifecycle `detected → prepared → filed` is layered on the
  already-landed `draft/submitted/accepted/rejected` states via
  `preparedAt` rather than new states — see `design.md` Decision 3.

### Requirement: The VAT tariffs are seeded and can be extended (REQ-TVRD-001)

On setup and on every repair run, shillinq SHALL load the statutory Dutch
VAT tariffs into the `VatTariff` register from the seed file in the
repository, without duplicating existing records. A tariffs page under
Belastingen SHALL list every tariff with its rate, category, return box and
dates, SHALL let an administrator add a tariff with its own code and dates,
and MUST NOT allow a statutory tariff to be changed or deleted.

#### Scenario: A new install has the five tariffs

- GIVEN a fresh install after the setup wizard
- WHEN an administrator opens the VAT tariffs page
- THEN it lists high 21 percent, low 9 percent, zero 0 percent, exempt and reverse charge, each marked statutory

#### Scenario: An administrator adds a future rate

- GIVEN the VAT tariffs page
- WHEN an administrator adds tariff mid-12 at 12 percent effective from 2027-01-01
- THEN the page lists it beside the statutory tariffs
- AND a repair run leaves it in place

### Requirement: VAT is calculated per line from the tariff valid on the document date (REQ-TVRD-002)

Every VAT calculation SHALL take a tariff code per line and use the rate of
the `VatTariff` with that code whose dates contain the document date. A
line with an unknown or expired tariff code MUST be refused with the code
and the date named; shillinq MUST NOT fall back to a default rate. The
legacy line codes BTW21, BTW9, BTW0 and VERLEGD SHALL resolve to the seeded
high, low, zero and reverse-charge tariffs.

#### Scenario: A time and expense invoice mixes two rates
<!-- @e2e exclude covered by tests/Unit/Service/BillableInvoiceVatTariffTest.php::testAMixedRateInvoiceIsTaxedPerTariff (phpunit) — hours at the high tariff and a book at the low tariff give EUR 210.00 and EUR 4.50 VAT -->

- GIVEN approved hours of EUR 1,000.00 at tariff high and a book of EUR 50.00 at tariff low, invoiced on 2026-10-05
- WHEN the bookkeeper generates the invoice
- THEN the invoice shows VAT EUR 210.00 on the hours and EUR 4.50 on the book

#### Scenario: A retired rate is refused
<!-- @e2e exclude covered by tests/Unit/Service/BillableInvoiceVatTariffTest.php::testARetiredTariffIsRefused (phpunit) — a tariff whose effective period has ended is refused on a 2026 invoice, with a message naming the tariff and the date -->

- GIVEN a line with a tariff whose effective period ended on 2018-12-31
- WHEN an invoice dated 2026-10-05 is generated with it
- THEN generation is refused with a message naming the tariff and the date

### Requirement: A VAT return is filed through its XBRL instance (REQ-TDF-001)

Pressing Submit on a prepared VAT return SHALL build its XBRL instance on
the Belastingdienst OB entry point valid for the period, validate it, and
hand it to the filing connection. The return SHALL show submitted, with
the Digipoort delivery reference, only when the connection reports the
delivery; it SHALL show accepted or rejected, with the error codes, when
the Belastingdienst's outcome is reported. When no filing connection is
configured, Submit MUST be refused with that reason and the return MUST
stay in draft.

#### Scenario: A bookkeeper files the Q3 return

- GIVEN the prepared and checked Q3 2026 return of Bakkerij De Korenbloem and a configured filing connection
- WHEN the bookkeeper presses Submit on the return page
- THEN the return shows submitted with a Digipoort delivery reference once integriq reports the delivery
- AND shows accepted after the Belastingdienst's outcome arrives

#### Scenario: Without a filing connection nothing is claimed

- GIVEN an instance without integriq's Digipoort connector
- WHEN the bookkeeper presses Submit on a prepared return
- THEN the refusal says SBR filing is not configured
- AND the return stays in draft and its XBRL file can be downloaded
