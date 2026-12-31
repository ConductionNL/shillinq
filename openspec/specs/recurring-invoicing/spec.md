---
status: done
---

# recurring-invoicing Specification

## Purpose
Manages recurring billing definitions as OpenRegister-managed profiles that reference Nextcloud addressbook contacts and generate ordinary AR invoices per period through a scheduled OpenRegister workflow, with no app-local cron or parallel invoice type. The capability covers declarative next-run-date calculation with month-end clamping, idempotent generation with bounded catch-up after downtime, a draft-to-ended profile lifecycle, optional annual price indexation, declarative notifications, and a manifest-driven UI with an exact next-invoice preview.

## Requirements

### Requirement: REQ-RIN-001 — The system SHALL store recurring billing definitions as an OpenRegister-managed `RecurringInvoiceProfile` schema with the customer referencing the Nextcloud addressbook

The `RecurringInvoiceProfile` schema MUST be declared in the ADR-037
register fragment `lib/Settings/register.d/recurring-invoicing.json` (NOT
the monolith) with `x-openregister-audit: true`. CRUD goes through
OpenRegister's generic object surface (ADR-022).

| Property | Type | Required | Purpose |
|---|---|---|---|
| `name` | string | Yes | Operator-facing profile name |
| `customerReference` | string (contact URI/UID) | Yes | NC addressbook contact; linked `CustomerMaster` resolved per AR conventions — no party schema invented |
| `lines` | array | Yes | Embedded: description (with period tokens), quantity, unitPrice, vatCode, revenueAccount FK, costCenter/dimensions FKs |
| `frequency` | enum | Yes | weekly, monthly, quarterly, semi-annually, annually |
| `interval` | integer | Yes | Multiplier (e.g. frequency=monthly, interval=2 → every 2 months); default 1 |
| `startDate` | date | Yes | First billing period start |
| `endCondition` | object | No | `{ endDate }` or `{ occurrenceCount }`; absent = open-ended |
| `invoiceDay` | integer | Yes | Day of period to invoice (1–31; clamped per REQ-RIN-003) |
| `nextRunDate` | date | Computed | Declared calculation (REQ-RIN-003) |
| `issueMode` | enum | Yes | draft-for-review (default), auto-issue |
| `deliveryChannel` | enum | Yes | email, peppol, none |
| `paymentTermsDays` | integer | Yes | Due-date offset on generated invoices |
| `indexationPercent` | decimal | No | Annual price indexation (REQ-RIN-006) |
| `indexationHistory` | array | No | Applied indexations (date, percent, price deltas) |
| `sepaCollection` | boolean | No | Route generated invoices into the SEPA DD flow [CHAINED] |
| `contractReference` | FK | No | Soft link to a `Contract` (contract-lifecycle-management), where one backs the billing |
| `status` | enum | Yes | Lifecycle state (REQ-RIN-005) |

#### Scenario: Operator creates a monthly hosting profile

- **GIVEN** an operator defines "Hosting Acme" for the Acme B.V. contact with one line "Hosting {month} {year}" at EUR 99.00 (VAT 21%), frequency monthly, invoiceDay 1, draft-for-review
- **WHEN** the profile is saved via OpenRegister's standard object API
- **THEN** it MUST be persisted in `draft` with `nextRunDate` computed, and no invoice MUST exist yet
@e2e exclude partly covered by tests/vitest/recurringInvoiceProfile.spec.js::recurringInvoiceProfile — payload builds a draft profile with normalised lines (vitest: the profile is built with status `draft`, a trimmed name and its priced line) and tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testNextRunDateCadences (phpunit: the next run date follows the frequency, interval and invoice day). That the profile is persisted through OpenRegister with its `nextRunDate` set, and that no invoice exists yet, is not asserted.

#### Scenario: Customer is a Nextcloud contact, not an invented schema
@e2e exclude schema-shape assertion verified by the register fragment + validate-registers, not observable UI behaviour

- **GIVEN** the register fragment of this change
- **WHEN** its schema declarations are inspected
- **THEN** only `RecurringInvoiceProfile` MUST be declared — no Customer/Party/Subscription-customer schema — and `customerReference` MUST hold the NC addressbook contact reference

### Requirement: REQ-RIN-002 — Generation SHALL produce an ordinary `ARInvoice` per period through the existing invoicing surfaces, scheduled by OpenRegister — no app-local cron and no parallel invoice type

A scheduled workflow MUST be declared on the profile schema (filter:
`status = active AND nextRunDate <= today`, evaluated at least daily by
OR's scheduled machinery; no TimedJob, no app cron, no invalid
`registerJob` registration). Each run generates, per due profile, one
standard `ARInvoice` carrying provenance fields `recurringProfileId` and
`billingPeriod`, with:

- line descriptions token-expanded (`{period}`, `{month}`, `{year}`,
  localized to the customer's document language),
- due date = issue date + `paymentTermsDays`,
- BTW computed by the standard per-line engine and the invoice number
  drawn from the normal no-gap sequence at issue [CHAINED:
  bookkeeping-quote-order-invoice REQ-QOI-006/007 — until that change
  lands, generation targets the AR-core `ARInvoice` surface and these
  clauses activate with it],
- delivery via the profile's channel (email, or Peppol UBL per REQ-QOI-008
  [CHAINED]),
- downstream behavior identical to a manual invoice: dunning, ageing,
  credit limits, payment links, bank matching — no special-casing anywhere.

Any thin generation executor PHP (only if not fully expressible
declaratively) is ADR-031 exception-path glue composing existing surfaces
via the real OR ObjectService API; it MUST contain no numbering, tax, or
delivery logic of its own.

#### Scenario: Due profile generates one ordinary invoice
@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testDueProfileGeneratesOrdinaryInvoice (phpunit)

- **GIVEN** an active monthly profile with `nextRunDate = today` and one line "Hosting {month} {year}", EUR 99.00, VAT 21%
- **WHEN** the scheduled generation runs
- **THEN** one `ARInvoice` MUST exist with the description expanded for the current period, EUR 20.79 VAT computed by the standard engine, `recurringProfileId` and `billingPeriod` set, and `nextRunDate` MUST have advanced one month

#### Scenario: Generated invoice is downstream-indistinguishable
@e2e exclude downstream dunning/ageing parity is backend behaviour, not a recurring-specific UI flow

- **GIVEN** a generated invoice that goes unpaid past its due date
- **WHEN** the existing dunning cadence evaluates
- **THEN** the invoice MUST enter dunning exactly as a manually created invoice would, with no recurring-specific code path

#### Scenario: Reviewer confirms no app-local scheduler
@e2e exclude a static code-scan rule with no screen; covered by tests/Unit/Docs/RecurringInvoicingIsDeclarativeTest.php::testNoAppLocalSchedulerExists (phpunit), which scans the four recurring classes, the job classes and Application

- **GIVEN** the shillinq codebase after this change
- **WHEN** scanned for TimedJob/cron registrations or invalid `IRegistrationContext::registerJob` calls introduced by this change
- **THEN** none MUST exist; scheduling lives in the declared OR workflow

### Requirement: REQ-RIN-003 — `nextRunDate` SHALL be a declared calculation with pinned month-end clamping, computed on civil dates in the administration's timezone

`nextRunDate` MUST be declared via `x-openregister-calculations` from
`frequency`, `interval`, `invoiceDay`, and the last generated
`billingPeriod`:

- `invoiceDay` greater than the target month's length clamps to the last
  day of that month (invoiceDay 31 → Feb 28/29, Apr 30, …).
- Anniversary dates of Feb 29 fall to Feb 28 in non-leap years.
- All date arithmetic uses civil dates in the administration's timezone —
  never UTC timestamps (a DST shift MUST NOT move an invoice day).

#### Scenario: Invoice day 31 clamps in short months

- **GIVEN** an active monthly profile with `invoiceDay = 31` whose last generated period is January 2027
- **WHEN** `nextRunDate` is computed
- **THEN** it MUST be 2027-02-28

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testNextRunDateClampsAndDoesNotStick (phpunit)

#### Scenario: Clamped month does not stick

- **GIVEN** the same profile after the February 2027 invoice generated on the 28th
- **WHEN** `nextRunDate` is computed for March
- **THEN** it MUST be 2027-03-31 (clamping is per-month, not destructive)

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testNextRunDateClampsAndDoesNotStick (phpunit)

### Requirement: REQ-RIN-004 — Generation SHALL be idempotent per profile and billing period, with bounded, explicit catch-up after downtime

Generation MUST be idempotent on the (profile, billing period) key, and
catch-up after downtime MUST be bounded and explicit.

- The pair (`recurringProfileId`, `billingPeriod`) is the idempotency key:
  if a non-cancelled invoice already exists for it, generation for that
  period MUST be a no-op.
- After missed runs (downtime, job backlog): `draft-for-review` profiles
  MUST generate all missed periods as drafts; `auto-issue` profiles MUST
  auto-generate at most ONE missed period (the newest) and hold the older
  missed periods in the profile's `heldPeriods` list (period, start, end, held
  at), surfaced on the profile detail for the operator to issue or skip each —
  never silently mass-issue. Later runs do not issue held periods, and
  `nextRunDate` moves past the newest period.

#### Scenario: Double-fired job generates nothing twice

- **GIVEN** a profile whose July 2026 invoice was generated
- **WHEN** the scheduled workflow fires again for the same period (replay, overlapping run)
- **THEN** no second invoice for `billingPeriod = 2026-07` MUST exist

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testRegenerationIsIdempotent (phpunit)

#### Scenario: Auto-issue catch-up is bounded
@e2e exclude covered by tests/Unit/Service/MissedPeriodHoldTest.php::testOneMissedPeriodIsIssuedAndTheOlderTwoAreHeld and tests/Unit/Controller/HeldPeriodControllerTest.php (phpunit); the detail page lists heldPeriods and offers issue and skip as manifest form actions over the held-periods route

- **GIVEN** an active auto-issue monthly profile and three missed periods after an outage
- **WHEN** the next scheduled run executes
- **THEN** exactly one missed period MUST be auto-issued, and the two older periods MUST be listed on the profile detail awaiting explicit operator action

#### Scenario: Cancelled invoice allows regeneration

- **GIVEN** a generated draft for `2026-07` that the operator cancelled because of a wrong price
- **WHEN** the operator corrects the profile and triggers generation for that period
- **THEN** a new invoice for `2026-07` MUST be generated (the cancelled one does not block the key)

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testCancelledInvoiceUnblocksRegeneration (phpunit)

### Requirement: REQ-RIN-005 — Profiles SHALL follow a declarative lifecycle — draft → active → paused → ended — where resume never silently back-generates

The lifecycle MUST be declared via `x-openregister-lifecycle`:

- `draft → active`: requires at least one line, a valid
  `customerReference`, and (for `auto-issue`) a rendered next-invoice
  preview acknowledgment (REQ-RIN-008).
- `active → paused`: generation stops; `nextRunDate` frozen.
- `paused → active`: `nextRunDate` recomputes forward from today; periods
  skipped while paused are listed for explicit manual generation, never
  auto-generated.
- `active/paused → ended`: on `endDate` passed, `occurrenceCount`
  exhausted (after the final generation), or manual end. `ended` is
  terminal; a new profile is created for re-engagements.

#### Scenario: Pause stops generation
@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testAPausedProfileGeneratesNothingAndKeepsItsNextRunDate (phpunit)

- **GIVEN** an active profile paused on the 15th with `nextRunDate` on the 1st of next month
- **WHEN** the scheduled workflow evaluates next month
- **THEN** no invoice MUST be generated while the profile is `paused`

#### Scenario: Resume skips the gap explicitly
@e2e exclude resume skip-list is backend scheduled behaviour, asserted via Newman not UI e2e

- **GIVEN** a profile paused for three months and then resumed
- **WHEN** resume executes
- **THEN** `nextRunDate` MUST point at the next upcoming period, and the three skipped periods MUST be listed on the profile detail for optional manual generation — none auto-generated

#### Scenario: Occurrence count ends the profile
@e2e exclude covered by RecurringInvoiceGeneratorTest::testOccurrenceCountEndsProfile and testRunScheduledGeneratesDueProfilesOnly (phpunit): generating the last remaining occurrence moves the profile to ended, and the scheduled run only picks active profiles, so an ended one is never run again.

- **GIVEN** an active profile with `occurrenceCount = 12` and 11 invoices generated
- **WHEN** the 12th invoice is generated
- **THEN** the profile MUST transition to `ended` (`remainingOccurrences` reaches 0) and the scheduled run MUST NOT pick it up again (it only reads `active` profiles)

### Requirement: REQ-RIN-006 — Optional annual indexation SHALL adjust unit prices transparently at each start-date anniversary

When `indexationPercent` is set, the system MUST adjust unit prices once
per start-date anniversary before generation.

When `indexationPercent` is set:

- At each `startDate` anniversary, unit prices on the profile lines MUST
  be increased by the percentage before that period's generation.
- Each application MUST append to `indexationHistory` (date, percent, per
  line old → new price), and an indexation-applied notification MUST fire
  (REQ-RIN-007) before the first indexed invoice is delivered.
- Indexation MUST apply at most once per anniversary year (idempotent),
  and changing `indexationPercent` MUST never retroactively recompute past
  invoices.

#### Scenario: Anniversary applies the indexation once
@e2e exclude indexation is declarative/backend behaviour, deferred executor step, not UI

- **GIVEN** an active profile started 2026-03-01 with `indexationPercent = 3.0` and a line at EUR 100.00
- **WHEN** the March 2027 generation cycle runs
- **THEN** the line MUST be EUR 103.00 with an `indexationHistory` entry recording 3.0% and 100.00 → 103.00, the March invoice MUST use the new price, and a re-run MUST NOT index to 106.09

### Requirement: REQ-RIN-007 — Recurring-billing events SHALL be notified via the x-openregister-notifications dialect — never imperative dispatch

The fragment MUST declare rules per ADR-031 and the
`shillinq-notifications` conventions, subjects in `nl` + `en`,
metadata-only (profile name, period, state — no amounts in subjects):

1. **Draft generated for review** — `created`-trigger on `ARInvoice`
   scoped to `recurringProfileId` present and draft state (or
   `updated`-rule equivalent per engine capabilities); recipient: profile
   owner (`{"kind":"field"}`).
2. **Generation failed** — `updated` trigger with field-change condition
   on the profile's `lastRunStatus = failed`; recipients: profile owner
   plus `{"kind":"object-acl","permission":"manage"}`.
3. **Profile ending soon** — `scheduled` trigger (intervalSec ≥ 86400)
   filtering active profiles whose final period is the next one;
   recipient: profile owner.
4. **Indexation applied** — `updated` trigger on `indexationHistory`
   change; recipient: profile owner.

No app-local dispatch code, listeners, or reminder background jobs
(gate-18).

#### Scenario: Review-mode draft notifies the owner
@e2e exclude the notification engine is OpenRegister's and has no app screen; the declaration is proven by tests/Unit/Docs/RecurringInvoicingIsDeclarativeTest.php::testTheDraftNotificationIsDeclaredInBothLanguages (phpunit): trigger, owner and bookkeeper recipients, and an nl and en subject naming the profile and the period. That alice receives it is the engine's, not asserted here

- **GIVEN** a draft-for-review profile owned by alice generates its July draft
- **WHEN** the OR notification engine evaluates the rules
- **THEN** alice MUST receive a notification naming the profile and period, with the subject available in both `nl` and `en`

#### Scenario: No imperative dispatch code exists
@e2e exclude a static code-scan rule with no screen; covered by tests/Unit/Docs/RecurringInvoicingIsDeclarativeTest.php::testNoImperativeNotificationDispatchExists (phpunit)

- **GIVEN** the shillinq codebase after this change
- **WHEN** scanned for app-local notification dispatch or reminder jobs introduced by this change
- **THEN** none MUST exist; all rules live in the `x-openregister-notifications` declarations (gate-18)

### Requirement: REQ-RIN-008 — The UI SHALL ship as ADR-037 manifest pages with an exact next-invoice preview, and all strings SHALL use ENGLISH source keys

The frontend MUST ship as the ADR-037 manifest fragment
`src/manifest.d/recurring-invoicing.json`:

- **Profiles index** — columns name / customer / frequency / next run /
  amount per period / status; filters on status and frequency; a
  recurring-total summary (sum of active per-period amounts, normalized
  monthly).
- **Profile detail** — definition, **next-invoice preview** rendering the
  exact would-be invoice (expanded tokens, line amounts, BTW, due date),
  generated-invoices history (the `recurringProfileId` filter on
  invoices), skipped/missed periods awaiting manual generation
  (REQ-RIN-004/005), indexation history, lifecycle actions.
- **Create/edit** as a modal in its own file under `src/modals/`;
  activation of an `auto-issue` profile MUST require the preview to have
  been rendered (REQ-RIN-005).

Every `NcSelect` carries `inputLabel` (ADR-004 gates). All new strings use
ENGLISH source keys with Dutch translations in the same change (e.g.
`t('shillinq', 'Next invoice on {date}')` → nl
`'Volgende factuur op {date}'`); notification subjects declared in both
`nl` and `en`.

#### Scenario: Preview shows the exact would-be invoice

- **GIVEN** a draft profile with line "Hosting {month} {year}", EUR 99.00, VAT 21%, invoiceDay 1
- **WHEN** the operator opens the next-invoice preview
- **THEN** it MUST render the expanded description for the next period, EUR 99.00 + EUR 20.79 VAT = EUR 119.79, and the computed due date — matching what generation would produce byte-for-byte in the document fields
@e2e exclude partly covered by tests/vitest/RecurringInvoiceProfileModalCoverage.spec.js::RecurringInvoiceProfileModal rendering shows the filled form, the lines and the preview with the tokens expanded (vitest: the profile modal lists each line with its `{month}` and `{year}` tokens expanded and the net amount per period). The VAT amount, the total, the due date and the match with the generated invoice are not asserted.

#### Scenario: Auto-issue requires a rendered preview
@e2e exclude no test asserts this yet and the rule is not built: the `activate` transition of the recurring profile schema only guards on at least one line and a customer, and no code records that a preview was rendered or acknowledged

- **GIVEN** a draft profile with `issueMode = auto-issue` whose preview has never been rendered
- **WHEN** activation is attempted
- **THEN** it MUST be rejected until the preview has been rendered and acknowledged

#### Scenario: Dutch UI renders translated strings from English keys

- **GIVEN** a user with locale `nl`
- **WHEN** the profiles index is rendered
- **THEN** labels MUST appear in Dutch, resolved from English source keys present in `l10n/en.json` and `l10n/nl.json`, and no Dutch source keys MUST exist in `t('shillinq', …)` calls

### Requirement: REQ-RIN-009: A generated invoice SHALL carry its lines as invoiceLines

`RecurringInvoiceGenerator::buildArInvoicePayload()` SHALL write each profile line
to `invoiceLines` with `lineId`, `itemName` (the description with its period
tokens expanded), `quantity`, `unitCode` `C62`, `netPrice`, `netAmount`,
`vatRate` and `vatCategory` (`S` above zero, `Z` at zero), and SHALL NOT write
`lines`. The totals SHALL stay as they are.

#### Scenario: A monthly retainer invoice keeps its line

- GIVEN a profile line "Retainer {month}", quantity 1, unit price 500, VAT 21, for period 2026-10
- WHEN the payload is built in Dutch
- THEN `invoiceLines[0]` has `itemName` "Retainer oktober", `netPrice` 500, `netAmount` 500, `vatRate` 21 and `vatCategory` S
- AND the payload has no `lines` key, and net 500, VAT 105, gross 605

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testAMonthlyRetainerInvoiceKeepsItsLine (phpunit)

### Requirement: REQ-RIN-010: A generated invoice SHALL write only declared fields and carry its number and period

ARInvoice SHALL declare `recurringProfileId` and `billingPeriod`, so the
double-billing guard of REQ-RIN-004 filters on fields OpenRegister keeps. The
payload SHALL carry `periodId` (the billing period, `YYYY-MM`) and an
`invoiceNumber` `REC-<yyyymm>-<first 8 of the profile id, upper case>-<nn>`, where
`nn` is one more than the invoices of that profile and period already present. Each
line SHALL carry the profile's `revenueAccount` as `glAccount`. Every payload key
and every line key SHALL be a declared ARInvoice property.

#### Scenario: The payload writes only declared fields
@e2e exclude covered by tests/Unit/Register/BillingPayloadDeclaredFieldsTest.php::testTheRecurringPayloadWritesOnlyDeclaredFields and tests/Unit/Register/BillingPayloadDeclaredFieldsTest.php::testTheRecurringPayloadCarriesNumberPeriodAndLineAccount (phpunit)

- GIVEN a profile with a revenue account and one line, for period 2026-10
- WHEN the payload is built
- THEN every key is declared on the effective ARInvoice and every line key on its lines
- AND `periodId` is `2026-10`, `invoiceNumber` starts `REC-202610-` and each line's `glAccount` is the revenue account

#### Scenario: A regenerated invoice after a cancellation gets its own number

- GIVEN a cancelled invoice for the profile and period
- WHEN the period is generated again
- THEN the new invoice's number ends in `-02`

@e2e exclude covered by tests/Unit/Service/RecurringInvoiceGeneratorTest.php::testCancelledInvoiceUnblocksRegeneration (phpunit)

### Requirement: REQ-RIN-011: Invoices generated before ARInvoice 0.16.0 SHALL get their provenance back where it can be derived

A post-migration repair step SHALL fill `recurringProfileId`, `billingPeriod` and
each line's `glAccount` on an ARInvoice that lacks them when exactly one
RecurringInvoiceProfile fits it: the same customer and administration, an invoice
date equal to the profile's invoice day clamped to that month, a month between the
profile's start and its last generated period, and the profile's net amount. The
period SHALL be the invoice date's month and a line's account the profile line's
`revenueAccount` at the same position. A field holding a value SHALL NOT be
written. When two profiles fit, the invoice SHALL be left alone. A second run SHALL
save nothing. A failure SHALL warn and never block the upgrade.

#### Scenario: A generated invoice gets its profile, period and line accounts

- GIVEN a monthly profile invoiced on the 5th, generated up to 2026-09, with two lines on accounts 8000 and 8010
- AND an invoice of 2026-03-05 for its customer and amount, without provenance
- WHEN the repair step runs
- THEN the invoice carries the profile id, billing period `2026-03` and the two accounts on its lines
- @e2e exclude repair step; covered by `BackfillArInvoiceProvenanceTest::testAGeneratedInvoiceGetsItsProfilePeriodAndLineAccounts`

#### Scenario: An invoice that does not fit is left alone

- GIVEN invoices on another day, with another amount, in a month never generated, or in another administration
- WHEN the repair step runs
- THEN none of them is saved
- @e2e exclude repair step; covered by `BackfillArInvoiceProvenanceTest::testAnInvoiceThatDoesNotFitTheProfileIsLeftAlone`

#### Scenario: Two fitting profiles leave the invoice alone

- GIVEN two profiles that both fit one invoice
- WHEN the repair step runs
- THEN the invoice is not saved and the summary counts one ambiguous invoice
- @e2e exclude repair step; covered by `BackfillArInvoiceProvenanceTest::testAnInvoiceTwoProfilesFitIsLeftAlone`

#### Scenario: A value already there is never overwritten

- GIVEN an invoice with its profile id and one line account already set
- WHEN the repair step runs
- THEN only the billing period and the other line's account are filled
- @e2e exclude repair step; covered by `BackfillArInvoiceProvenanceTest::testAValueAlreadyThereIsNeverOverwritten`

#### Scenario: A second run saves nothing

- GIVEN the repair step ran once
- WHEN it runs again
- THEN it saves nothing
- @e2e exclude repair step; covered by `BackfillArInvoiceProvenanceTest::testASecondRunSavesNothing`

### Requirement: Ending a subscription records a reason (REQ-SCX-001)

The end transitions of `RecurringInvoiceProfile` SHALL record a cancellation
with a reason code from a fixed list, an optional text, who cancelled (staff or
customer), when it was requested and when it takes effect. A staff member MUST
choose a reason code other than `not-given`; a customer MAY leave the reason
out.

#### Scenario: Staff end a subscription

- GIVEN a bookkeeper on the recurring profile page of Personal training 10 lessen
- WHEN they choose End and pick the reason Too expensive
- THEN the profile shows state ended, reason Too expensive, cancelled by staff and the effective date
@e2e exclude partly covered by tests/Unit/Lifecycle/CancellationReasonGuardTest.php::testAStaffEndWithACodeProceeds (phpunit: an end by a signed-in staff member with the reason `too-expensive` is allowed). That the profile then shows state ended, the reason, who cancelled and the effective date is not asserted.

#### Scenario: Staff cannot end without a reason

- GIVEN the same bookkeeper
- WHEN they choose End without picking a reason
- THEN the end is refused with the message that a cancellation reason is required

@e2e exclude covered by tests/Unit/Lifecycle/CancellationReasonGuardTest.php::testAStaffEndWithoutACodeIsRefused (phpunit)

### Requirement: The cancellation reasons are reported (REQ-SCX-002)

The Reports page SHALL offer a cancellation reasons report that shows, per
quarter of the effective date, the number of ended subscriptions and the lost
monthly recurring amount per reason code, for the current administration.

#### Scenario: The owner reviews why members left
@e2e exclude covered in part by tests/Unit/Settings/CancellationReasonsReportTest.php::testTheAggregationGroupsEndedSubscriptionsByQuarterAndReason and ::testTheReportPageChartsTheSameFields (phpunit): the register aggregates ended subscriptions per quarter and reason code with a count and the summed lost monthly amount, and the Reports page charts and lists exactly those fields. Not asserted: the figures themselves (ten ended, four for switched provider), which OpenRegister computes from the aggregation, and the rendered page

- GIVEN ten subscriptions of Sportschool De Kracht ended in the third quarter of 2026, four for switched provider
- WHEN the owner opens Cancellation reasons from the Reports page
- THEN the third quarter shows 10 ended subscriptions with switched provider as the largest reason at 4 and its lost monthly amount
