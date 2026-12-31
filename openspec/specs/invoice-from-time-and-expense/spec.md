---
status: done
---

# Spec: Invoice from Time + Expense

**Status:** done
**Scope:** shillinq-bookkeeping
**Tier:** T2
**Depends on:** `obligation-financial-administration` (approved), `rate-card-engine` (approved), `retainer-billing-engine` (approved)

**OpenSpec changes:**
- [time-expense-invoice-intake](../../changes/archive/2026-07-12-time-expense-invoice-intake/) _(archived 2026-07-12)_ — adds the authenticated, idempotent `POST /apps/shillinq/api/billing/time-intake` ingress that materialises a pipelinq-approved time batch into one draft `BillableInvoice` (T&M), unblocking the pipelinq `time-billing-handoff-emit` consumer. Own spec now lives at [time-expense-invoice-intake](../time-expense-invoice-intake/spec.md).

## Purpose

This specification defines invoice generation from approved time entries and expense records, supporting multiple billing models (T&M, fixed-fee, milestone, retainer, mixed). It extends the `Invoice` and `InvoiceLine` registers with time/expense tracking, rate card integration, and GL posting. All requirements use RFC 2119 language (MUST, SHOULD, MAY).

---

## Requirements



### Requirement: Invoice Schema Extensions

The `Invoice` register (from `obligation-financial-administration`) MUST be extended with the following fields:

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| billingModel | enum | Yes | One of: t_and_m, fixed_fee, milestone, retainer, mixed |
| timeEntryIds | array of string | No | References to TimeEntry IDs included in this invoice |
| expenseIds | array of string | No | References to Expense IDs included in this invoice |
| rateCardId | string | No | Reference to RateCard applied (if T&M model) |
| retainerScheduleId | string | No | Reference to RetainerSchedule applied (if retainer/mixed model) |
| lineItemsByModel | json | No | Metadata: count and total per source type (time_entry, expense, retainer_charge, fixed_fee) |
| summary | json | No | Summary object: {netAmount, vatAmount, grossAmount, currency} |
| posted | boolean | No | Whether invoice has been posted to AR (default: false) |

**Schema Type**: Extension of existing `Invoice` register; backward-compatible

#### Scenario: Create Invoice for T&M Project

- **GIVEN** a TimeEntry list with approved entries (dates 2026-05-01 to 2026-05-20, total 60 hours, mixed rates)
- **WHEN** operator invokes InvoiceGenerationService with billingModel=t_and_m, rateCardId=rate-consulting, timeEntryIds=[], expenseIds=[]
- **THEN** service queries RateCard to resolve hourly rates (e.g., €150/hr for Senior, €100/hr for Junior)
- **AND** service generates Invoice with billingModel=t_and_m, rateCardId=rate-consulting, timeEntryIds populated
- **AND** invoice is persisted with status=draft

@e2e exclude covered by tests/Unit/Service/InvoiceGenerationBillableRateTest.php::testATimeAndMaterialInvoiceIsSavedAsADraftOfItsPricedHours (phpunit)

#### Scenario: Create Invoice for Fixed-Fee Project

- **GIVEN** a fixed-fee engagement for €50,000
- **WHEN** operator invokes InvoiceGenerationService with billingModel=fixed_fee, timeEntryIds=[list of 200 hours], expenseIds=[]
- **THEN** service generates Invoice with billingModel=fixed_fee, single line item for €50,000 (time entries are not shown as line items, only in metadata)
- **AND** invoice.lineItemsByModel shows time_entry count but zero cost (hours logged for audit only)

---

### Requirement: InvoiceLine Schema Extensions

The `InvoiceLine` register MUST be extended with the following fields:

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| sourceType | enum | Yes | One of: time_entry, expense, retainer_charge, fixed_fee, manual |
| rateApplied | json | No | {rate (in cents), currency, rateCardVersion, effectiveDate} for time entries |
| billableUnits | number | No | Hours (for time) or count (for expenses) before multipliers |
| markup | number | No | Markup percentage applied (0-100); default 0 |
| modelSpecificFields | json | No | {milestoneId, milestoneCompletedAt} for milestone model; {retainerMonth} for retainer; {} for others |
| costAmount | number | Yes | Final line item cost in cents after rate × units × (1 + markup) |

**Schema Type**: Extension of existing `InvoiceLine` register; backward-compatible

#### Scenario: Time Entry Line Item with Rate Snapshot

- **GIVEN** a TimeEntry with 40 hours, resource=Senior Consultant, hourlyRate=€150/hr (from RateCard)
- **WHEN** invoice is generated
- **THEN** InvoiceLine is created with sourceType=time_entry, billableUnits=40, rateApplied={15000 cents, EUR, v1, 2026-05-21}, costAmount=600000
- **AND** rateApplied is snapshot'd; if RateCard changes later, this line item retains the original rate

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testATimeLineCarriesTheRateSnapshotAndTheUnits (phpunit)

#### Scenario: Expense Line Item

- **GIVEN** an Expense with amount €150, category=Travel
- **WHEN** invoice is generated
- **THEN** InvoiceLine is created with sourceType=expense, billableUnits=1, costAmount=15000
- **AND** rateApplied is null (expenses are not rate-based)

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testAnExpenseLineIsOneUnitWithoutARate (phpunit)

#### Scenario: Retainer Charge Line Item

- **GIVEN** a RetainerSchedule for €3,000/month, invoice month=May 2026
- **WHEN** invoice is generated with billingModel=retainer
- **THEN** InvoiceLine is created with sourceType=retainer_charge, billableUnits=1, costAmount=300000, modelSpecificFields={retainerMonth: "2026-05"}
- **AND** this line item is mandatory for retainer model

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testTheRetainerChargeLineIsMandatory (phpunit)

---

### Requirement: Invoice Generation Service

A new `InvoiceGenerationService.php` MUST provide the following methods:

- `draftInvoice(InvoiceGenerationRequest $request): Invoice` — drafts invoice from time entries + expenses, applies rates, calculates totals
- `validateInvoice(Invoice $invoice): ValidationResult` — checks for duplicate source IDs, validates billing model consistency
- `postInvoice(Invoice $invoice): Obligation` — marks invoice as posted, creates AR Obligation, posts GL entries
- `calculateNetAmount(array $lineItems): int` — sums line item costs in cents

#### Scenario: Draft T&M Invoice with Rate Lookup

- **GIVEN** InvoiceGenerationRequest with billingModel=t_and_m, rateCardId=rate-consulting, timeEntryIds=[time-001, time-002], expenseIds=[exp-001]
- **WHEN** draftInvoice() is called
- **THEN** service queries RateCard for hourly rates matching time entry resource types
- **AND** service creates InvoiceLines: line 1 (time-001, 40 hrs × €150), line 2 (time-002, 20 hrs × €100), line 3 (exp-001, €150)
- **AND** totalCost = 40×150 + 20×100 + 150 = €8,150 (before VAT)
- **AND** invoice is saved with status=draft

#### Scenario: Validate Prevents Double-Invoicing

- **GIVEN** an existing posted Invoice with timeEntryIds=[time-001, time-002]
- **AND** a draft InvoiceGenerationRequest with timeEntryIds=[time-002, time-003] (overlap: time-002)
- **WHEN** validateInvoice() is called
- **THEN** validation fails with error "Source ID time-002 is already in posted invoice 2026-001"
- **AND** draftInvoice() returns error; invoice is not created

@e2e exclude covered in part by tests/Unit/Service/InvoiceGenerationRechargeTest.php::testOnlyTheOverlappingTimeEntryIsNamedInTheRefusal (phpunit: with a posted invoice billing te-0 and te-1, a draft request for te-1 and te-3 is refused with a conflict that names the posted invoice and te-1 but not te-3, and no invoice is saved). The code has no separate validateInvoice() and words the conflict as 'Conflict: source ids already invoiced', not 'Source ID ... is already in posted invoice'

#### Scenario: Post Invoice Creates Obligation

- **GIVEN** a draft Invoice with status=draft, grossAmount=10000, creditor=ClientBV, recipient=MyBV
- **WHEN** postInvoice() is called
- **THEN** invoice.status is set to posted, invoice.posted=true
- **AND** an Obligation is created: obligationNumber=generated, amount=10000, creditor=ClientBV, dueDate=invoiceDate+30days
- **AND** GL entries are posted: Debit AR (accounts receivable increase), Credit Revenue (revenue recognition by model type)

@e2e exclude covered by tests/Unit/Scenario/InvoicePostingScenariosTest.php::testPostingADraftOpensAnObligationForTheGrossAmount (phpunit)

---

### Requirement: Billing Model Logic (T&M, Fixed-Fee, Milestone, Retainer, Mixed)

A new `BillingModelEngine.php` MUST implement billing model-specific calculations:

#### T&M (Time & Materials)

**Formula**: `invoiceAmount = Σ(time_hours × hourlyRate) + Σ(expenses) + markup%`

#### Scenario: T&M with Mixed Resources

- **GIVEN** TimeEntries: 40 hrs @ €150 (Senior), 20 hrs @ €100 (Junior), Expenses: €200
- **WHEN** BillingModelEngine.calculateT_AND_M() is called
- **THEN** result = (40×150) + (20×100) + 200 = €8,200
- **AND** line items are grouped by (rate, resource, date) for clarity

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testMixedResourcesAreBilledPerResourceAndRate (phpunit)

#### Fixed-Fee

**Formula**: `invoiceAmount = flatFee + Σ(expenses)` (time entries are ignored for billing; shown only in audit trail)

#### Scenario: Fixed-Fee Hides Time Detail

- **GIVEN** billingModel=fixed_fee, flatFee=€50,000, timeEntryIds with 200 hours, expenseIds=[€1,000 travel]
- **WHEN** invoice is generated
- **THEN** line items show: [flatFee €50,000, expenses €1,000]; time entries do NOT appear as separate line items
- **AND** invoice.lineItemsByModel shows time_entry count (200 hrs) but zero cost
- **AND** invoice total = €51,000

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testFixedFeeHidesTheTimeDetail (phpunit)

#### Milestone

**Formula**: `invoiceAmount = milestoneAmount + Σ(expenses)` (milestone must be marked complete; time entries shown in metadata)

#### Scenario: Milestone Invoice on Completion

- **GIVEN** a Milestone with name="Design Phase", budgetAmount=€25,000, status=completed, completionDate=2026-05-20
- **AND** timeEntryIds logged against this milestone (e.g., 100 hours design work)
- **WHEN** invoice is generated for this milestone
- **THEN** invoice.billingModel=milestone, lineItems=[{milestoneAmount €25,000, description "Design Phase"}]
- **AND** invoice.lineItemsByModel shows time_entry count (100 hrs) in metadata but not as cost
- **AND** invoice total = €25,000

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testAMilestoneBillsItsBudgetOnCompletion (phpunit)

#### Retainer

**Formula**: `invoiceAmount = monthlyRetainer + Σ(timeEntryOverage × hourlyRate) + Σ(expenses)`

#### Scenario: Retainer with T&M Overage

- **GIVEN** RetainerSchedule amount=€3,000/month, hourlyRate=€100 for overage (threshold is 30 hrs/month)
- **AND** TimeEntries for May 2026: 50 hours (20 hours over threshold)
- **AND** Expenses: €500
- **WHEN** invoice is generated
- **THEN** line items: [retainer €3,000, overage (20 hrs × €100) €2,000, expenses €500]
- **AND** invoice total = €5,500

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testARetainerBillsTheOverageOverTheThreshold (phpunit)

#### Mixed

**Formula**: `invoiceAmount = monthlyRetainer + Σ(timeEntryOverage) + flatFeeAmount + Σ(expenses)` (combines retainer base, T&M overage, optional fixed fee, and expenses)

#### Scenario: Mixed Model (Retainer + Setup Fee + Overage)

- **GIVEN** billingModel=mixed with: retainer €2,000, setupFee €1,000 (one-time), hourlyRate for overage €120
- **AND** TimeEntries for May 2026: 60 hours (assume 40 hrs included in retainer, 20 hrs overage)
- **AND** Expenses: €300
- **WHEN** invoice is generated
- **THEN** line items: [retainer €2,000, setup €1,000, overage (20 hrs × €120) €2,400, expenses €300]
- **AND** invoice total = €5,700

@e2e exclude covered by tests/Unit/Scenario/BillingModelLinesScenariosTest.php::testAMixedInvoiceAddsTheSetupFee (phpunit)

---

### Requirement: GL Posting on Invoice Posting

When an Invoice is posted (moved from draft to posted), GL entries MUST be created:

- **Debit** Account: 1130 (Accounts Receivable) | Amount: grossAmount | Description: invoice reference
- **Credit** Account: Revenue (determined by model type) | Amount: netAmount | Description: invoice reference
- **Credit** Account: 1150 (VAT Payable) | Amount: vatAmount | Description: invoice reference

#### Scenario: GL Posting for T&M Invoice

- **GIVEN** Invoice with billingModel=t_and_m, netAmount=€8,000, vatAmount=€1,680, grossAmount=€9,680
- **WHEN** postInvoice() is called
- **THEN** GL entries are posted:
  - Debit 1130 (AR) €9,680
  - Credit 4100 (T&M Revenue) €8,000
  - Credit 1150 (VAT Payable) €1,680
- **AND** Journal Entry is created with isBalanced=true, audit trail logs GL posting

@e2e exclude covered by tests/Unit/Scenario/InvoicePostingScenariosTest.php::testTheJournalDebitsReceivablesAndCreditsRevenueAndVat (phpunit)

#### Scenario: GL Posting for Fixed-Fee Invoice

- **GIVEN** Invoice with billingModel=fixed_fee, netAmount=€40,000, vatAmount=€8,400, grossAmount=€48,400
- **WHEN** postInvoice() is called
- **THEN** GL entries are posted:
  - Debit 1130 (AR) €48,400
  - Credit 4200 (Fixed-Fee Revenue) €40,000
  - Credit 1150 (VAT Payable) €8,400

@e2e exclude covered by tests/Unit/Scenario/InvoicePostingScenariosTest.php::testTheJournalDebitsReceivablesAndCreditsRevenueAndVat (phpunit)

---

### Requirement: Admin Invoice Interface

An admin Vue component `InvoiceGenerator.vue` MUST provide:

1. **Billing Model Selection** — dropdown: t_and_m, fixed_fee, milestone, retainer, mixed
2. **Date Range Filter** — from/to dates to select time entries and expenses
3. **Rate Card Selector** — dropdown for T&M model (optional for other models)
4. **Retainer Schedule Selector** — dropdown for retainer/mixed models (optional for other models)
5. **Line Item Review** — table showing all line items with: sourceType, description, units, rate, cost, VAT
6. **Total Summary** — net amount, VAT, gross amount; currency (EUR)
7. **Actions** — "Save as Draft", "Preview PDF", "Post to AR"

#### Scenario: Admin Generates T&M Invoice

- **GIVEN** admin on Invoice Generator page
- **WHEN** they select billingModel=t_and_m, dateRange=May 1-31, rateCard=rate-consulting
- **THEN** component queries time entries and expenses for date range
- **AND** displays line items table with rates resolved from rate card
- **AND** shows total: €8,200 (T&M) + €200 (expenses) = €8,400; with VAT €1,764, total €10,164
- **AND** admin can "Save as Draft" to create invoice, or "Preview PDF" to see formatted invoice

#### Scenario: Admin Generates Fixed-Fee Invoice

- **GIVEN** admin selecting billingModel=fixed_fee
- **WHEN** they input flatFee=€50,000, select timeEntries (for audit), select expenses €1,000
- **THEN** component shows line items: [fixed-fee €50,000, expenses €1,000]; time entries are not shown as costs
- **AND** total = €51,000 + VAT €10,710 = €61,710

---

### Requirement: Invoice PDF Generation

Invoice PDF MUST be generated using a template with the following sections:

1. **Header** — creditor name, VAT, address; recipient name, VAT, address; invoiceNumber, invoiceDate, dueDate
2. **Line Items Table** — line number, description, quantity, unitPrice, amount, VAT rate
3. **Totals** — net, VAT (itemized by rate: 21%, 9%, 6%, 0%), gross
4. **Payment Terms** — payment conditions, IBAN, BIC
5. **Footer** — notes, legal terms, generated date

#### Scenario: Export Invoice to PDF

- **GIVEN** a posted Invoice with invoiceNumber=2026-001
- **WHEN** admin clicks "Export PDF"
- **THEN** PDF is generated with: creditor/recipient details, line items, VAT breakdown (21% on most, 0% on certain items if applicable), total €9,680
- **AND** PDF is named invoice-2026-001.pdf and downloadable

---

### Requirement: Deduplication and Conflict Detection

Before generating invoice, system MUST check for duplicate source IDs:

- `deduplicateSourceIds(timeEntryIds, expenseIds): ConflictReport` — returns list of timeEntryIds/expenseIds already referenced in posted/draft invoices in overlapping date ranges
- If conflicts found, draftInvoice() returns error with conflict details; no invoice is created

#### Scenario: Prevent Duplicate Time Entry

- **GIVEN** posted Invoice 2026-001 with timeEntryIds=[time-001, time-002]
- **AND** draft InvoiceGenerationRequest with timeEntryIds=[time-002, time-003]
- **WHEN** draftInvoice() is called
- **THEN** validation fails: "Conflict: time-002 is already invoiced in 2026-001"
- **AND** user must resolve conflict (cancel old invoice, or exclude time-002 from new invoice)

@e2e exclude covered by tests/Unit/Service/InvoiceGenerationRechargeTest.php::testATimeEntryOfAPostedInvoiceIsNotBilledAgain (phpunit)

---

### Requirement: Retainer Schedule Integration

For retainer/mixed billing models, system MUST query RetainerSchedule and apply monthly retainer amount:

- `RetainerSchedule.monthlyAmount` — deducted from T&M overage (if applicable)
- `RetainerSchedule.effectiveDate` — determines which retainer amount applies (if schedule changes mid-project)
- Retainer month is stored in InvoiceLine.modelSpecificFields for audit trail

#### Scenario: Apply Monthly Retainer from Schedule

- **GIVEN** RetainerSchedule with monthlyAmount=€3,000, effectiveDate=2026-01-01
- **AND** invoice month=May 2026 (within effective date)
- **WHEN** postInvoice() is called with billingModel=retainer
- **THEN** line item is created: retainer €3,000 (month=May 2026)
- **AND** if retainer schedule changes (e.g., increases to €4,000), this historical invoice retains €3,000

@e2e exclude covered by tests/Unit/Service/InvoiceGenerationGoldenTest.php::testAMonthlyRetainerIsBilledFromTheScheduleAndKeptAfterItChanges (phpunit)

---

### Requirement: VAT/BTW Compliance (Dutch)

Invoices MUST comply with Dutch VAT law:

- `Invoice.vatRate` is one of: 21% (standard), 9% (reduced), 6% (super-reduced), 0% (exempt)
- `Invoice.grossAmount = netAmount + (netAmount × vatRate)`
- Invoice displays VAT as "BTW" (Dutch term)
- Invoice includes creditor VAT number and recipient VAT number
- PDF invoice shows VAT breakdown per rate

#### Scenario: Invoice with Mixed VAT Rates

- **GIVEN** Invoice with line items:
  - Senior Consultant (21% VAT): €400 net → €484 gross
  - Books (6% VAT): €100 net → €106 gross
- **WHEN** invoice is totaled
- **THEN** total net = €500, total VAT = €84+€6 = €90, total gross = €590
- **AND** PDF shows VAT breakdown: 21% VAT €84, 6% VAT €6

---

@e2e exclude covered by tests/Unit/Service/VATCalculationServiceTest.php::testAConsultantLineAt21AndBooksAt6TotalAndBreakDownPerRate (phpunit)

### Requirement: The generate page lists unbilled hours to tick (REQ-STEB-001)

`BillableInvoiceGenerate` SHALL list the approved, billable hours on the chosen
project in the chosen period that no `draft` or `posted` `BillableInvoice`
references, each with person, date, hours, the rate the chosen rate card
resolves and the amount, and SHALL let the user tick hours instead of typing
ids. The page MUST NOT offer a free-text id field for hours.

#### Scenario: A project manager bills a month of hours

- GIVEN 12.5 approved hours on project Renovatie Kade 12 in October 2026 and rate card Standaard 2026 at EUR 95 an hour
- WHEN the project manager opens the Generate invoice page, chooses customer Woningcorporatie Het Anker, the project and October 2026
- THEN the page lists the hours with a total of EUR 1,187.50
- AND ticking them and choosing Save as draft writes one invoice line for them

#### Scenario: Billed hours are not offered again

@e2e exclude covered by tests/Unit/Service/Billing/BillableWorkServiceTest.php::testBilledHoursAndItemsAreLeftOut (phpunit: hours on a draft or posted invoice are left out and the hours stay available as an empty list) and tests/vitest/invoiceGeneratorTickLists.spec.js::says every hour is already invoiced when the project has none left (vitest: the page says so) (phpunit, vitest)

- GIVEN the October hours already sit on draft invoice 2026-T-0031
- WHEN the project manager opens the Generate invoice page for the same project and month
- THEN the hours list is empty and says every hour in the period is already on an invoice

#### Scenario: Without an hours source the page says so

- GIVEN no hours source is connected on the instance
- WHEN the project manager opens the Generate invoice page
- THEN the hours list shows that hours are not available because the hours app is not connected, not a total of zero

### Requirement: The generate page lists unbilled pass-through expenses to tick (REQ-STEB-002)

`BillableInvoiceGenerate` SHALL list the pass-through receipts, mileage and per
diem items linked to the chosen customer whose claim is approved or posted and
that no `draft` or `posted` `BillableInvoice` references, each with cost,
markup and amount, and SHALL let the user tick items. Items MAY come from
several claims and one claim's items MAY be billed on different invoices.

#### Scenario: A consultant's travel and parking are recharged

@e2e exclude covered by tests/Unit/Service/Billing/BillableWorkServiceTest.php::testOnlyTheCustomersPassThroughItemsOfBillableClaimsAreListed (phpunit: the train and parking receipts are listed with cost, markup and amount, a reimbursable receipt is not) and tests/vitest/invoiceGeneratorTickLists.spec.js::lists hours with their rate and amount and expenses with cost, markup and amount (vitest) (phpunit, vitest)

- GIVEN a posted claim of S. de Vries with a pass-through train receipt of EUR 42.80 and a parking receipt of EUR 12.50 for Woningcorporatie Het Anker
- WHEN the project manager chooses that customer on the Generate invoice page
- THEN both receipts are listed with their cost, markup and amount
- AND a reimbursable receipt on the same claim is not listed

### Requirement: A recharged expense line carries its cost, markup and VAT treatment (REQ-STEB-003)

A billed expense item SHALL produce one invoice line whose amount is the cost
plus the locked markup, with a `recharge` record of cost, markup rate, markup
amount and VAT treatment. The line SHALL take the VAT rate of the invoice's main
supply, unless the user marks the item as a disbursement paid in the client's
name, in which case the line MUST be outside the VAT base and carry the
mention "Verschotten, buiten de btw-grondslag".

#### Scenario: A train ticket bought at 9 percent is recharged at 21 percent

- GIVEN the train receipt with a cost of EUR 42.80 excluding VAT, bought at 9 percent VAT, and a 10 percent markup rule, on an invoice whose hours are at 21 percent
- WHEN the invoice is drafted
- THEN the line shows EUR 47.08 at 21 percent VAT, with cost EUR 42.80 and markup EUR 4.28

@e2e exclude covered by tests/Unit/Service/InvoiceGenerationRechargeTest.php::testTickedItemsAreRechargedWithMarkupAndTheirVatTreatment (phpunit)

#### Scenario: A land registry extract is a disbursement

- GIVEN a receipt of EUR 3.70 for a land registry extract, ticked as a disbursement
- WHEN the invoice is drafted
- THEN the line shows EUR 3.70 without VAT and the mention that it is outside the VAT base

@e2e exclude covered by tests/Unit/Service/BillingModelEngineRechargeTest.php::testDisbursementIsBilledWithoutVatAndCarriesTheMention (phpunit)

## Cross-References

- **ADR-000**: Data model; references Invoice, InvoiceLine, TimeEntry, Expense, RateCard, RetainerSchedule, Obligation
- **obligation-financial-administration** (T2): provides Invoice and Obligation base schemas
- **rate-card-engine** (T2): provides RateCard register and rate lookup
- **retainer-billing-engine** (T2): provides RetainerSchedule register and retainer deduction logic
