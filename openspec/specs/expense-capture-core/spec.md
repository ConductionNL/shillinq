---
status: done
---

# Spec: expense-capture-core

**Status:** proposed
**Scope:** shillinq
**Tier:** T2 (compliance + operations)
**Depends on:** `../add-shillinq-general-ledger/specs/bookkeeping-general-ledger/spec.md` (T1 GL),
`../add-shillinq-multi-currency/specs/multi-currency/spec.md` (FX conversion)

## Purpose

This specification defines the requirements for expense capture core in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements



### REQ-EC-001: Expense capture SHALL be declared as `Receipt`, `MileageEntry`, `PerDiem`, and `ExpenseClaimEntry` registers

Expense capture MUST be expressed as four new registers in
`lib/Settings/shillinq_register.json` per ADR-024:

- `Receipt` — scanned/uploaded receipt image with amount, date, and
  expense category.
- `MileageEntry` — journey log with distance, vehicle type, and
  auto-calculated reimbursement per km.
- `PerDiem` — daily travel allowance claimed per country and night
  count.
- `ExpenseClaimEntry` — operator-curated batch bundling N receipts
  + mileage journeys + per-diem days for approval and reimbursement.

Posting an `ExpenseClaimEntry` MUST materialise exactly one balanced
GL entry with per-line cost-centre allocation per the T1
REQ-JE-007 pattern.

No custom database tables, no parallel storage. Per ADR-022, every
register consumes OR's audit-trail-immutable and RBAC abstractions.

#### Scenario: Reviewer confirms no parallel expense table

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes or `appinfo/info.xml`
  table declarations naming `receipt`, `mileage_*`, `per_diem`,
  `expense_claim`, or `expense_*`
- **THEN** no such classes or declarations SHALL exist.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testNoExpenseMapperOrTableExists (phpunit)

#### Scenario: GL entry materialises with cost-centre allocation

- **GIVEN** T2 is live and an `ExpenseClaimEntry` `EXP-2026-0001` is
  posted with 2 receipts tagged to different cost centres
- **WHEN** its materialised GL entry is inspected
- **THEN** the GL entry MUST carry two debit lines (one per cost
  centre) + one credit line to the expense-control account; **AND**
  each line MUST carry the cost-centre code.

### REQ-EC-002: The `Receipt` schema SHALL capture photo, amount, date, currency, and category

The system SHALL satisfy this requirement: The `Receipt` schema SHALL capture photo, amount, date, currency, and category.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `receiptNumber` | string | Yes | Shillinq-side sequential ID per administration |
| `photoUri` | string | Yes | URI to uploaded photo (S3, FS, or docudesk) |
| `extractedText` | string | No | OCR placeholder; populated in T3 |
| `amount` | number ≥ 0 | Yes | Receipt total in the receipt's original currency |
| `currency` | string (ISO 4217) | Yes | Original currency code (EUR, USD, GBP, etc.) |
| `amountInBaseCurrency` | number ≥ 0 | Yes | Amount converted to base (EUR) at capture time |
| `exchangeRate` | number | No | Conversion rate used (for audit); null if amount was already in base |
| `receiptDate` | date | Yes | Date on the receipt |
| `category` | string | Yes | Expense category (travel, meals, supplies, etc.) |
| `description` | string | No | Operator-entered notes or vendor name |
| `claimId` | string | No | FK to parent `ExpenseClaimEntry`; null until claim is created |
| `costCentreCode` | string | No | Cost centre allocation for this receipt (may differ per claim) |
| `vendorName` | string | No | Vendor or business where expense was incurred |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:DigitalDocument` (per shillinq
config.yaml `rules.specs`).

#### Scenario: Schema validator accepts a foreign-currency receipt
<!-- @e2e exclude covered by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testAForeignCurrencyReceiptValidatesAndConvertsAtTheRate (phpunit) — the test validates a 45.00 USD receipt carrying exchangeRate 0.92 against the Receipt schema and evaluates the declared conversion to 41.40, both currencies kept on the object; mutation-checked -->

- **GIVEN** the schema
- **WHEN** a receipt with `{amount: 45.00, currency: "USD", exchangeRate: 0.92}` is saved
- **THEN** validation MUST pass; `amountInBaseurrency` MUST be set to
  `45.00 × 0.92 = 41.40` EUR; both the original currency and
  converted amount MUST be retained for audit.

#### Scenario: Schema rejects negative amount

- **GIVEN** the schema
- **WHEN** a receipt with `amount: -25.00` is saved
- **THEN** validation MUST fail with a "non-negative amount" error.

@e2e exclude covered by tests/Unit/Scenario/ExpenseCaptureClaimScenariosTest.php::testAReceiptWithANegativeAmountIsRefused (phpunit)


#### Scenario: Photo URI is required before claim submission

- **GIVEN** a receipt with `photoUri: null`
- **WHEN** the operator attempts to add it to a claim
- **THEN** validation MUST fail with a "photo required" error.

### REQ-EC-003: The `MileageEntry` schema SHALL capture distance, rate, and auto-calculated total

The system SHALL satisfy this requirement: The `MileageEntry` schema SHALL capture distance, rate, and auto-calculated total.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `mileageNumber` | string | Yes | Shillinq-side sequential ID per administration |
| `journeyDate` | date | Yes | Date the journey occurred |
| `fromLocation` | string | Yes | Starting address or city |
| `toLocation` | string | Yes | Ending address or city |
| `distance` | number > 0 | Yes | Distance in kilometres (manual or from maps) |
| `vehicleType` | enum | Yes | One of: car, motorcycle, van, bicycle |
| `ratePerKm` | number > 0 | Yes | Applied rate in EUR per km (looked up from master table per fiscal year) |
| `totalAmount` | number > 0 | Yes | Auto-calculated: `distance × ratePerKm` |
| `purpose` | string | No | Reason for travel (business meeting, client visit, etc.) |
| `claimId` | string | No | FK to parent `ExpenseClaimEntry`; null until claim is created |
| `costCentreCode` | string | No | Cost centre for allocation |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:Thing` (per shillinq config.yaml).

#### Scenario: Mileage auto-calculates total

- **GIVEN** the schema and master rate: 2026 car in NL = €0.21/km
- **WHEN** a `MileageEntry` with `{distance: 150, vehicleType: "car", ratePerKm: 0.21}` is saved
- **THEN** `totalAmount` MUST be auto-set to `150 × 0.21 = 31.50` EUR.


#### Scenario: Zero or negative distance is rejected

- **GIVEN** the schema
- **WHEN** a journey with `distance: 0` is saved
- **THEN** validation MUST fail with a "positive distance required" error.

@e2e exclude covered by tests/Unit/Scenario/ExpenseCaptureClaimScenariosTest.php::testAJourneyWithZeroOrNegativeDistanceIsRefused (phpunit)


### REQ-EC-004: The `PerDiem` schema SHALL capture country, nights, and auto-looked-up daily rate

The system SHALL satisfy this requirement: The `PerDiem` schema SHALL capture country, nights, and auto-looked-up daily rate.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `perDiemNumber` | string | Yes | Shillinq-side sequential ID per administration |
| `travelStartDate` | date | Yes | First day of travel |
| `travelEndDate` | date | Yes | Last day of travel |
| `nightCount` | integer | Yes | Number of nights away from home base |
| `country` | string (ISO 3166-1 alpha-2) | Yes | Country where travel occurred (NL, FI, US, etc.) |
| `dailyRate` | number > 0 | Yes | Official daily allowance rate in EUR per day (looked up from master table per country + fiscal year) |
| `allowanceAmount` | number > 0 | Yes | Auto-calculated: `nightCount × dailyRate` |
| `description` | string | No | Purpose of travel |
| `claimId` | string | No | FK to parent `ExpenseClaimEntry`; null until claim is created |
| `costCentreCode` | string | No | Cost centre for allocation |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:Offer` per existing `PerDiem`
definition in ADR-000.

#### Scenario: Per-diem auto-calculates allowance
<!-- @e2e exclude covered by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testThePerDiemAllowanceIsTheNightsTimesTheMasterRate (phpunit) — the allowance is a calculation declared on the PerDiem schema; the test evaluates it for 2 nights at the 125.00 master rate and asserts 250.00; mutation-checked -->

- **GIVEN** the schema and master rate: 2026 NL = €125/day
- **WHEN** a `PerDiem` with `{travelStartDate: "2026-06-01", travelEndDate: "2026-06-03", nightCount: 2, country: "NL", dailyRate: 125.00}` is saved
- **THEN** `allowanceAmount` MUST be auto-set to `2 × 125.00 = 250.00` EUR.

#### Scenario: Night count mismatch is warned but not rejected
<!-- @e2e exclude covered by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testANightCountThatDoesNotMatchTheDatesIsWarnedAboutNotRejected (phpunit) — the warning is a calculation of severity warning on the PerDiem schema; the test asserts the warning text for an off-by-one night count, null for a matching one, and that the object still passes schema validation; mutation-checked -->

- **GIVEN** a `PerDiem` with `travelStartDate` and `travelEndDate` spanning 3 calendar days
- **WHEN** `nightCount: 2` is entered (off by 1 night)
- **THEN** validation MUST issue a warning (not an error); operator may override.

#### Scenario: Invalid country code is rejected
<!-- @e2e exclude covered by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testAnUnknownCountryCodeIsRejectedAndAValidOneStillPasses (phpunit) — the country is an enum of the ISO 3166-1 alpha-2 codes on the PerDiem schema; the test validates country XX and asserts the error, and asserts NL, DE, US and ZW pass -->

- **GIVEN** the schema
- **WHEN** a `PerDiem` with `country: "XX"` is saved
- **THEN** validation MUST fail with an "invalid country" error.

<!-- @e2e exclude spec drift, no test can hold: the PerDiem schema only requires a two-character country and nothing checks that it is a real code (a per-diem with country "XX" validates); the schema needs the rule (story ConductionNL/shillinq#4536) -->


### REQ-EC-005: The `ExpenseClaimEntry` schema SHALL group N receipts, mileage, and per-diem into one claim

The system SHALL satisfy this requirement: The `ExpenseClaimEntry` schema SHALL group N receipts, mileage, and per-diem into one claim.

| Field | Type | Required | Purpose |
|---|---|---|---|
| `claimNumber` | string | Yes | Shillinq-side sequential ID per administration (e.g., EXP-2026-0001) |
| `employeeId` | string | Yes | FK to Person (employee submitting the claim) |
| `submittedDate` | datetime | No | Timestamp when claim was submitted |
| `fromDate` | date | Yes | Start date of expense period covered |
| `toDate` | date | Yes | End date of expense period covered |
| `totalAmount` | number | Yes | Sum of all `Receipt.amountInBaseurrency` + `MileageEntry.totalAmount` + `PerDiem.allowanceAmount` |
| `currency` | string | Yes | Always EUR (base currency) per T2; T5 adds multi-currency claims |
| `description` | string | No | Claim summary or business purpose |
| `receiptIds` | array of string | No | FKs to linked `Receipt` records |
| `mileageIds` | array of string | No | FKs to linked `MileageEntry` records |
| `perDiemIds` | array of string | No | FKs to linked `PerDiem` records |
| `approvalState` | enum | Yes | One of: `not-required`, `pending`, `approved`, `rejected` (per REQ-EC-006) |
| `state` | enum | Yes | One of: `draft`, `submitted`, `approved`, `posted`, `reimbursed`, `disputed`, `voided` (per REQ-EC-007) |
| `glTransactionId` | string | No | Back-reference to materialised GL entry once posted |
| `costCentreAllocations` | object | No | Map of `{costCentreCode: percentage}` for claim-wide allocation (overrideable per line) |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:Invoice`.

#### Scenario: Claim auto-sums line totals
<!-- @e2e exclude covered by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testAClaimTotalIsTheSumOfItsReceiptsMileageAndPerDiem (phpunit) — the total is the claimTotalAmount aggregation declared on ExpenseClaimEntry; the test applies its sources to a receipt of 50.00, mileage of 31.50 and a per-diem of 250.00 and asserts 331.50, with another claim's receipt left out -->

@e2e exclude covered in part by tests/Unit/Scenario/ExpenseCaptureClaimScenariosTest.php::testTheClaimTotalIsDeclaredAsTheSumOfItsThreeKindsOfLine (phpunit: the claimTotalAmount aggregation sums receipt, mileage and per-diem amounts into totalAmount; OpenRegister runs it, so the 331.50 total is not asserted)

- **GIVEN** a claim with:
  - Receipt €50.00
  - Mileage €31.50
  - Per-diem €250.00
- **WHEN** the claim is created
- **THEN** `totalAmount` MUST be auto-set to €331.50.

<!-- @e2e exclude spec drift, no test can hold: the ExpenseClaimEntry schema declares no calculation, so its totalAmount is only described in text and nothing sums the linked items; the schema needs the rule (story ConductionNL/shillinq#4536) -->


#### Scenario: Empty claim is rejected
<!-- @e2e exclude covered by tests/Unit/Lifecycle/ExpenseClaimGuardTest.php::testRequireCostCentresAndItemsDeniesEmptyClaim (phpunit) — the submit precondition requireCostCentresAndItems refuses a claim with no receipt, mileage or per-diem and permits one with a single item (testRequireCostCentresAndItemsPermitsAClaimWithOneItem) -->

- **GIVEN** a claim with no receipts, mileage, or per-diem
- **WHEN** the operator attempts to submit
- **THEN** validation MUST fail with a "claim must have at least one expense item" error.


### REQ-EC-006: `ExpenseClaimEntry` approval SHALL consume OR's approval-workflow; no app-local approval table

`ExpenseClaimEntry` MUST consume OR's approval-workflow extension via
`x-openregister-lifecycle.requires` on the `submitted → approved`
transition. Approval policy (threshold amounts, dual control for claims
above €5 000, role of eligible approvers) MUST be configured through
OR's approval-workflow configuration — NOT through an app-local
approver table or per-shillinq approval service. Per ADR-022
anti-pattern list.

The `approvalState` field tracks the OR workflow's state.

#### Scenario: Below-threshold claim auto-approves
@e2e exclude partly covered by tests/Unit/Register/ExpenseApprovalThresholdsTest.php::testAClaimOfThreeHundredFiftyEuroAutoApproves and ::testTheAutoApproveBandEndsAtFiveHundredEuro (phpunit): the register declares claims up to and including EUR 500 as `auto-approve` with `approvalState: not-required`; changing the band fails the test. The draft to approved transition itself runs in OpenRegister's approval engine and is not asserted here.

- **GIVEN** an administration policy "claims ≤ €500 auto-approve"
- **WHEN** an operator submits a €350 claim
- **THEN** the claim MUST transition `draft → approved` directly
  with `approvalState: not-required`.

#### Scenario: Above-threshold claim requires approver
@e2e exclude partly covered by tests/Unit/Register/ExpenseApprovalThresholdsTest.php::testAClaimOfFifteenHundredEuroGoesToAManager (phpunit): the register routes a EUR 1,500 claim to the manager role. The draft to submitted transition, `approvalState: pending` and the notification are OpenRegister's approval engine and are not asserted here.

- **GIVEN** an administration policy "claims > €1 000 require a manager approver"
- **WHEN** an operator submits a €1 500 claim
- **THEN** the claim MUST transition `draft → submitted` with
  `approvalState: pending`; **AND** the configured approver MUST
  receive an OR notification.

#### Scenario: Reviewer confirms no parallel approval table

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` Mapper classes naming
  `expense_approval_*`, `approval_*`, `approver_*`
- **THEN** no such classes or declarations SHALL exist.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testNoApprovalMapperOrTableExists (phpunit)

### REQ-EC-007: `ExpenseClaimEntry` SHALL declare a declarative draft → submitted → approved → posted → reimbursed lifecycle

`ExpenseClaimEntry` MUST declare an `x-openregister-lifecycle` block
with the following states + transitions:

| From | To | Trigger | Guard |
|---|---|---|---|
| `draft` | `submitted` | operator submit | all line items have `costCentreCode` set |
| `submitted` | `approved` | approver action | REQ-EC-006 approval-workflow guard |
| `submitted` | `rejected` | approver action | `approvalState` becomes `rejected`, returns to `draft` for revision |
| `approved` | `posted` | operator post (or auto on approval per policy) | balanced materialisation per T1 REQ-JE-007 pattern; `FiscalPeriod` is `open` per REQ-PC-004 |
| `draft` | `posted` | operator post (when approval policy = `not-required`) | same guards as above |
| `posted` | `reimbursed` | payment-match event or operator payment record | reimbursement amount MUST equal or exceed `totalAmount` (per REQ-EC-008) |
| `posted` | `disputed` | operator action | payment held; investigation note recorded |
| `disputed` | `posted` | operator action (resolution) | materialised GL entry remains valid |
| `posted` | `voided` | operator action | materialised GL entry MUST already be reversed per T1 REQ-GL-004 |

No PHP service implements transitions. Per ADR-031 and T1's REQ-JE-007
pattern, the lifecycle is declared in the schema.

#### Scenario: Posting an approved claim materialises balanced GL
@e2e exclude partly covered by tests/Unit/Lifecycle/Action/MaterialiseExpenseClaimTest.php::testAnApprovedClaimPostsABalancedTransactionAndNamesIt (phpunit): the posted transaction balances and the claim is handed its id. That the claim's own state becomes `posted` is the declared lifecycle transition, not asserted here.

- **GIVEN** an `ExpenseClaimEntry` in state `approved` with valid line items
- **WHEN** the operator posts it
- **THEN** a balanced GL entry MUST be materialised (debit expense lines
  per cost centre per the claims' line costs, credit expense-control account per
  `Account` flagged `isExpenseControlAccount`); **AND** the claim
  state MUST become `posted`; **AND** `glTransactionId` MUST
  reference the new transaction.

#### Scenario: Missing cost-centre blocks submission

- **GIVEN** a draft claim with a receipt lacking `costCentreCode`
- **WHEN** the operator attempts to submit
- **THEN** the transition MUST fail with a "all lines must have a cost centre" error.


### REQ-EC-008: Photo upload SHALL accept JPEG, PNG, and PDF file types with size limit

Receipt photo upload MUST validate:
- File type: JPEG, PNG, or PDF
- Maximum file size: 10 MB per file
- Resolution (JPEG/PNG): minimum 150 DPI for legibility

If OR's `x-openregister-calculations` cannot express file-type and
size validation, ADR-031's exception path applies: a single-method
`OCA\Shillinq\Validation\PhotoValidator::validate(UploadedFile
$file): bool` ships, ~30 LOC, cited in the implementation.

#### Scenario: JPEG photo upload succeeds

- **GIVEN** a 2 MB JPEG receipt photo
- **WHEN** uploaded
- **THEN** the `Receipt.photoUri` MUST be populated; validation passes.

@e2e exclude covered by tests/Unit/Validation/PhotoValidatorTest.php::testTheSpecifiedUploadsPassOrFail (phpunit)

#### Scenario: Non-image file is rejected

- **GIVEN** a `.txt` file
- **WHEN** attempted to be uploaded as a receipt
- **THEN** validation MUST fail with a "unsupported file type" error.

@e2e exclude covered by tests/Unit/Validation/PhotoValidatorTest.php::testTheSpecifiedUploadsPassOrFail (phpunit)

#### Scenario: File exceeding 10 MB is rejected

- **GIVEN** a 15 MB JPEG
- **WHEN** uploaded
- **THEN** validation MUST fail with a "file too large (max 10 MB)" error.

@e2e exclude covered by tests/Unit/Validation/PhotoValidatorTest.php::testTheSpecifiedUploadsPassOrFail (phpunit)

### REQ-EC-009: Multi-currency conversion SHALL use rates from the multi-currency capability; stored in base EUR

Receipt capture in foreign currency MUST:
1. Look up the exchange rate for the receipt date from the
   multi-currency capability's rate snapshot.
2. If rate unavailable, prompt operator to enter manual rate or use
   prior-day rate (with warning).
3. Convert the receipt amount to base (EUR) and store both original
   and converted amounts.
4. Record the rate used for audit immutability (claim locked at
   submission date prevents rate retroactive changes).

#### Scenario: Receipt in USD auto-converts to EUR
@e2e exclude covered in part by tests/Unit/Register/ExpenseCaptureCalculationsTest.php::testAUsdReceiptConvertsToTheEuroValueOfTheDay (phpunit: 108.00 USD at the day's rate of 1/1.08 gives 100.00 EUR, and a EUR receipt keeps its amount). Not asserted: that `exchangeRate` is recorded as 1.08

- **GIVEN** multi-currency rates: 2026-06-01: EUR 1.00 = USD 1.08
- **WHEN** a receipt with `amount: 108.00 USD` and `receiptDate: "2026-06-01"` is captured
- **THEN** `amountInBaseurrency` MUST be set to `108.00 ÷ 1.08 = 100.00` EUR;
  `exchangeRate` MUST be recorded as `1.08`.

#### Scenario: Rate unavailable prompts operator for manual entry

- **GIVEN** a receipt in USD from a date with no rate snapshot
- **WHEN** uploaded
- **THEN** the operator MUST be prompted to enter a manual rate or
  select a nearby date's rate.

### REQ-EC-010: Expense claim approval workflow SHALL route escalations per threshold policy

Approval routing for expense claims MUST:
- Route claims below threshold automatically to approval-not-required.
- Route claims at/above threshold to designated approvers (e.g., manager,
  CFO, finance team).
- Support dual-control for claims above €5 000 (two independent
  approvals required).
- Support delegation during out-of-office periods per the
  `DelegationRule` abstraction (existing in OR).

Per ADR-022, all configuration is through OR's approval-workflow UI,
not through app-local tables.

#### Scenario: Escalation chain routes to CFO for high claims
@e2e exclude partly covered by tests/Unit/Register/ExpenseApprovalThresholdsTest.php::testAClaimOfSixThousandEuroGoesToTheCfoWithDualControl (phpunit): the register routes a EUR 6,000 claim to the cfo role with `dualControl: true`, and EUR 5,000 to the manager. The notifications and the pending state until both approve are OpenRegister's approval engine and are not asserted here.

- **GIVEN** an administration policy:
  - Claims ≤ €500: auto-approve
  - €500 < Claims ≤ €5 000: manager approval
  - Claims > €5 000: CFO approval (dual control)
- **WHEN** a €6 000 claim is submitted
- **THEN** both the CFO and a secondary approver MUST receive notifications;
  the claim MUST remain in `approvalState: pending` until both approve.

#### Scenario: Reviewer confirms no app-local escalation table

- **GIVEN** the shillinq codebase
- **WHEN** scanned for `lib/Db/` or `src/` code defining approval
  thresholds or escalation routing
- **THEN** no such code SHALL exist outside `openregister` configuration.

@e2e exclude covered by tests/Unit/Scenario/NoParallelStorageScenariosTest.php::testNoExpenseCodeDefinesApprovalThresholdsOrEscalationRouting (phpunit)

### REQ-EC-011: Expense report aggregation SHALL group by category, cost centre, and date range

`x-openregister-aggregations` query MUST support:
- Grouping by expense category (travel, meals, supplies, etc.)
- Grouping by cost centre
- Time range filtering (from-date to-date)
- Summation of amounts per group
- Exclusion of `voided` and `disputed` claims

Results exported as CSV or PDF for management reporting and tax audit.

#### Scenario: Report groups expenses by category and cost centre

- **GIVEN** claims posted in a fiscal period with receipts tagged:
  - Travel / CC100: €500
  - Travel / CC200: €300
  - Meals / CC100: €150
- **WHEN** a report is generated grouping by category + cost centre
- **THEN** the report MUST show:
  - Travel / CC100: €500
  - Travel / CC200: €300
  - Meals / CC100: €150

### REQ-EC-012: Expense claim materialisation SHALL post a balanced GL entry with cost-centre allocation per T1 pattern

The system SHALL satisfy this requirement: Expense claim materialisation SHALL post a balanced GL entry with cost-centre allocation per T1 pattern.

When an `ExpenseClaimEntry` transitions `approved → posted`, a
balanced GL entry MUST be materialised:

**Debit lines** (per expense item):
- `Receipt`: debit expense account per category, cost centre per
  `Receipt.costCentreCode`, amount = `Receipt.amountInBaseurrency`
- `MileageEntry`: debit mileage-reimbursement account, cost centre per
  `MileageEntry.costCentreCode`, amount = `MileageEntry.totalAmount`
- `PerDiem`: debit per-diem account, cost centre per
  `PerDiem.costCentreCode`, amount = `PerDiem.allowanceAmount`

**Credit line** (one):
- Credit the expense-payable account (or bank account if immediate
  reimbursement), amount = sum of all debits

**Back-reference**:
- `ExpenseClaimEntry.glTransactionId` ← UUID of materialised GL entry
- GL line carries `subLedgerType: "expense"`, `subLedgerRef: "<ExpenseClaimEntry UUID>"`

Per T1 REQ-JE-007, the materialisation is triggered by the lifecycle
transition, not by imperative code.

#### Scenario: Two-line claim materialises two debit lines

- **GIVEN** an approved claim with:
  - Receipt €50 / Travel / CC100
  - Mileage €30 / Mileage-reimbursement / CC200
- **WHEN** posted
- **THEN** GL entry MUST show:
  - Debit 4100 (Travel expense) CC100: €50
  - Debit 4300 (Mileage) CC200: €30
  - Credit 2100 (Expense payable): €80

@e2e exclude covered by tests/Unit/Lifecycle/Action/MaterialiseExpenseClaimTest.php::testATwoLineClaimPostsTwoDebitLinesAndOneCredit (phpunit)

### REQ-EC-013: Manifest navigation SHALL include Receipts, Expense Claims, and Mileage Log

Four manifest entries MUST be declared in `src/manifest.json`:

1. **Receipts** (`type: index` + `type: detail`)
   - Index: list all receipts, filterable by category, date, amount, currency
   - Detail: view / edit / delete a single receipt photo + metadata

2. **Expense Claims** (`type: index` + `type: detail`)
   - Index: list all claims, filterable by employee, date range, status, approval state
   - Detail: view claim, add/remove line items, submit for approval, post

3. **Mileage Log** (`type: index` + `type: detail`)
   - Index: list all mileage journeys, filterable by vehicle type, date, cost centre
   - Detail: view journey details, edit distance / location, recalculate total

All pages MUST be integrated into the standard shillinq navigation
sidebar.

#### Scenario: Receipts page lists and filters by category

- **GIVEN** the shillinq UI
- **WHEN** navigating to Receipts
- **THEN** a list of all receipts MUST display with columns: date,
  vendor, category, amount (base currency), status; filtering by
  category, date range, and status MUST be available.

#### Scenario: Expense Claims detail page shows all linked items

- **GIVEN** a posted `ExpenseClaimEntry` with 3 receipts + 2 mileage + 1 per-diem
- **WHEN** the detail page is opened
- **THEN** all 6 line items MUST be visible in a tabbed interface (Receipts,
  Mileage, Per-Diem) with subtotals per tab.

### Requirement: Expense categories name an expense account (REQ-ECM-001)

Shillinq SHALL keep per administration a list of expense categories, each with a
code, a Dutch and an English name, an expense account, a VAT deduction rule and
whether it is active,
editable on an Expense categories settings page. Saving a category MUST be
refused when its account does not exist in the administration's chart or is not
an expense account. New administrations on the RGS template SHALL receive a seeded
list.

#### Scenario: A bookkeeper maps software subscriptions

- GIVEN a bookkeeper on the Expense categories page of Adviesbureau Kade B.V.
- WHEN they set category Software en abonnementen to account 4340
- THEN the category shows 4340 Software en SaaS-abonnementen

#### Scenario: A balance sheet account is refused

- GIVEN the same page
- WHEN the bookkeeper sets a category to account 1100
- THEN the save is refused with the message that the account is not an expense account

### Requirement: A receipt takes its category from the list (REQ-ECM-002)

The receipt form SHALL offer the administration's active categories for
`Receipt.category`, and existing free-text categories SHALL be mapped once to a
category code, with those that match none set to uncategorised and listed for a
bookkeeper.

#### Scenario: Capturing a lunch receipt

- GIVEN a consultant capturing a receipt of EUR 37.50 for a lunch with a client
- WHEN they open the category field
- THEN they choose Maaltijden en representatie from the list rather than typing text

### Requirement: Each expense line resolves to an account in a fixed order (REQ-ECM-003)

When an expense claim posts, each receipt line SHALL take the account an operator
confirmed on the receipt, else its category's account; mileage and per diem lines
SHALL take the administration's mileage and per diem accounts, and the claim
total SHALL go to the administration's expense payable account. A line without
an account MUST stop the post with a message naming the line. A docudesk account
suggestion SHALL be shown next to the resolved account and MUST NOT replace it
without a person confirming it.

#### Scenario: A claim posts itself

- GIVEN an approved claim of S. de Vries with a train receipt of EUR 42.80 including EUR 3.53 VAT in Openbaar vervoer, a lunch receipt of EUR 37.50 in Maaltijden en representatie whose VAT is not deducted, and 86 km of mileage at EUR 0.23
- WHEN the bookkeeper posts the claim on its expense claim page
- THEN the posted transaction debits 4510 EUR 39.27, VAT receivable EUR 3.53, 4440 EUR 37.50 and 4530 EUR 19.78, and credits 2200 EUR 100.08

#### Scenario: An uncategorised receipt stops the post

- GIVEN a claim with one receipt left uncategorised and no confirmed account
- WHEN the bookkeeper posts it
- THEN the post is refused naming that receipt and the claim stays approved

### Requirement: A submitted claim is checked against the spending policy (REQ-ECM-004)

Submitting an expense claim SHALL check each line against the limit its
category carries in the administration's reimbursement policy. A line over
its limit SHALL hold the claim for approval and show the limit it passed. A
claim within every limit SHALL go on without that step.

#### Scenario: A hotel night over the limit holds the claim

- **GIVEN** a policy limit of EUR 150 per night for category hotel
- **WHEN** an employee submits a claim with a EUR 210 hotel night
- **THEN** the claim waits for approval and the line shows the EUR 150 limit

@e2e exclude covered by tests/Unit/Lifecycle/Action/HoldClaimOverCategoryLimitActionTest.php::testAHotelNightOverTheLimitHoldsTheClaim (phpunit)

#### Scenario: A claim within the limits goes on

- **GIVEN** the same policy
- **WHEN** an employee submits a claim with a EUR 120 hotel night
- **THEN** the claim goes on without the approval step

