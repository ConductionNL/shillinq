# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added
- Online payment links (`receivables-payment-links`). An open invoice carries a
  signed pay link on its PDF ("Betaal online") and in its mail, the portal's
  Pay now and a case's leges request reach a checkout, and Send payment link is
  disabled with the reason while no provider is connected. **Setup:** configure
  and connect a payment source in Integriq (Mollie, or Integriq's test source
  for a trial), and set shillinq's app config `pay_link_page_url` to
  Portaliq's guest pay page (https); without it no link is printed. The guest
  page itself is Portaliq's (ConductionNL/portaliq#2667).
- VAT rates from the register, and partly deductible costs
  (`tax-vat-rates-and-deductibility`). The five statutory VAT tariffs (high
  21, low 9, zero, exempt, reverse-charge) are now **seeded on every install
  and upgrade**, marked statutory and read-only; an administrator adds a rate
  with its own code and dates under Taxes > VAT rates. Every VAT calculation
  uses the tariff valid on the document date and refuses an unknown or
  expired code; there is no default rate any more. Legacy line codes are
  mapped once: `BTW21` to high, `BTW9` to low, `BTW0` to zero, `VERLEGD` to
  reverse-charge. A ledger account gains a deductible percentage
  (**default 100**, so nothing changes until it is set) and a private-share
  account; a cost line below 100 percent, on a purchase invoice, AP
  transaction or journal entry, posts its deductible share with its input
  VAT and the rest plus the VAT on it to the private-share account, marked
  non-deductible. A line can override the account's percentage.
- E-invoices over Peppol through Integriq (`sales-einvoice-exchange`). Send
  e-invoice hands the invoice to Integriq's Peppol connection, with the UBL file
  and the hybrid PDF stored in the administration's Files folder; delivery
  status and rejections come back to the invoice. A self-billed invoice a
  customer sends over Peppol becomes a draft sales invoice when the customer has
  a self-billing agreement, and is refused with a reason otherwise. See
  `docs/user-guide/bookkeeping/peppol-einvoicing.md`.
  **Upgrade step**: invoices the old send path left at queued were never sent.
  Run `occ shillinq:einvoice:requeue` to list them and, once you confirm, send
  them again.
- Time and expense billing by ticking (`sales-time-and-expense-billing`). The
  Generate invoice page lists the unbilled hours of the chosen project and
  the customer's unbilled pass-through receipts, mileage and per diem items
  to tick, instead of id fields. A recharged item is billed at cost plus the
  markup locked when its claim was submitted, at the VAT rate of the
  invoice's main supply, or outside the VAT base when ticked as a
  disbursement. A pass-through claim moves to invoiced once all its items
  are on posted invoices. `BillableInvoice` (0.2.0) gains `expenseItemRefs`,
  `BillableInvoiceLine` (0.2.0) gains `recharge`.
  **Known limit:** `PassThroughMarkupRule.markupValue` has two decimals
  (`multipleOf 0.01` of a fraction), so a 12.5 percent markup cannot be
  stored. See `docs/invoice-from-time-and-expense.md`.
- Purchase orders reach the supplier (`purchasing-order-dispatch-and-receipt`).
  **Orders marked sent before this change were not delivered**: the send only
  logged the Peppol message or the email and then marked the order sent. Peppol
  now goes through integriq's Peppol connector (pending until integriq reports
  the delivery) and email through integriq's mail channel (sent only when it
  accepts the message); without integriq both send buttons are disabled with
  the reason. Re-send any order that must reach its supplier. The order's state
  now lives in `statusCode` only; a repair step aligns orders still marked sent
  in the old `lifecycleState` field. Service receipts get their own pages under
  Purchasing, and Confirm service on an order with service lines.
- Sending sales invoices (`sales-invoice-sending`). A customer carries a
  payment term, a delivery method (email, Peppol, post or none) and an invoice
  email; new invoices take their due date from the term. An issued invoice is
  sent from its page by email with the PDF attached or by the customer's
  delivery method, Peppol falling back to email; Send selected sends up to 200
  invoices in a background batch; New invoice batch bills one set of lines to
  up to 200 customers, each due by their own term, optionally issued and sent,
  and a retried batch writes nothing twice; recurring profiles with email
  delivery send what they issue. See `docs/guides/send-invoices.md`.
- Web shop orders become sales invoices (`sales-webshop-orders`). An order a
  shop connector in integriq writes is invoiced once per channel and shop
  order number, on a matched or new business customer or the channel's
  consumer debtor, at the domestic, OSS or reverse-charge VAT its buyer
  routes to; a paid order is settled on the channel's clearing account and a
  refund or cancellation becomes a credit note. Orders that cannot be
  invoiced are refused with the reason. New pages: Sales → Web shop orders,
  and Web shop channels under the settings gear.
- Automatic payment reminders (`receivables-automatic-dunning`). A daily job
  marks issued invoices past their due date as overdue and sends each overdue
  invoice the stage that is due on its customer's ladder, by email with the
  invoice attached. Registered post, the collection agency and a customer
  without an email address become manual stages and notify the
  `ar-controller` group. **Reminders ship switched off**: nothing is sent
  until an administrator chooses Switch on reminders on an administration.
  See `docs/user-guide/bookkeeping/payment-reminders.md`.
- An app granted `payment.request` in the `paymentActionApps` app config raises a
  payment request through the leaf with nobody signed in
  (`PaymentRequestLeafProvider::createAsApp`, shillinq#1836). See
  `docs/api/payment-request-leaf.md`.
- Read-only MCP tool surface (`shillinq-mcp-adoption`, ADR-063) — new
  `lib/Settings/register.d/zzz-mcp-tool-surface.json` declares the
  `x-openregister-mcp` dialect on 12 curated schemas (`ARInvoice`,
  `SupplierInvoice`, `CustomerMaster`, `Payment`, `Account`,
  `GLTransaction`, `UrenRegistratie`, `ExpenseClaimEntry`, `Project`,
  `VatReturn`, `TrialBalance`, `BankStatement`) — `search` + `get` only,
  `scope: read`, `readOnlyHint: true`. OpenRegister derives 24
  `shillinq.{schema}.{verb}` tools from the declaration; **zero write
  verbs** (`create`/`update`/`delete`) are declared on any of shillinq's
  482 unique schema slugs — refused outright per design.md D3 (financial
  writes are a real-money/Archiefwet hazard and the ledger is legally
  append-only). Credential- and BSN-bearing schemas
  (`WidgetAccessKey`, `ConfirmationToken`, `Employee`, `Werknemer`,
  `IBAangifte`, `IB47Record`) are excluded outright (D4). No PHP, no MCP
  provider — shillinq ships none and this change adds none; the fragment
  is inert until OpenRegister's `SchemaDerivedToolProvider` is deployed.
- Aansluiting (tie-out) framework (`bookkeeping-aansluitingen`) — new
  `Aansluiting`/`AansluitingResult` registers, `AansluitingCalculator`
  (pure tolerance/diff engine), `AansluitingService` (compute/explain/
  resolve/reopen orchestrator), `AansluitingResolutionGuard` lifecycle
  guard, and `AansluitingController` (`POST /api/aansluitingen/...`)
  implementing a declarative-first (ADR-031) tie-out framework: each
  `Aansluiting` declares source A, source B, an expected relationship
  (`equal` / `equal-with-sign-flip`), and a tolerance; `compute()` resolves
  both totals, computes the signed difference and bucket-level drill-down
  (`lineDeltas`), auto-resolves within-tolerance results, and otherwise
  opens an `open -> explained -> resolved` operator workflow with an
  audit-trailed explanation. Ships two resolvers: BTW-ledger -> aangifte
  (reuses `VATReturnService::computeCurrentDeclarations()`/
  `::fetchFiledDeclarations()`; cross-references an existing
  `VatCorrection` from `btw-suppletie-detection` rather than duplicating
  it) and subledger -> GL control account (AR/Debiteuren 1300,
  AP/Crediteuren 1600) — the comparison
  `PeriodCloseAssistantService::detectOpenSubLedger()` never made (it only
  counts draft/unposted `GLTransaction`s, never a control-account balance
  against a subledger total). New manifest navigation:
  `Bookkeeping > Aansluitingen` + `Aansluiting Resultaten`. Four more
  aansluitingen (year-end balance pack, ICP<->rubriek-3b, bank-balance
  tie-out extending `bookkeeping-reconciliation-reports`, XAF/auditfile
  completeness) are named follow-up work, not implemented in this change.
- BTW suppletie detection (`btw-suppletie-detection`) — new
  `VatSuppletieDetectionService::detect()`/`::prepare()` engine implementing
  REQ-VBTW-013/014: detects drift between a filed `VATReturn` and its
  underlying GL ledger by re-running `VATReturnService`'s GL-derivation
  logic (new non-mutating `computeCurrentDeclarations()`) and diffing it
  against the persisted as-filed `VATDeclaration` snapshot, compiles the
  per-rubriek deltas, decides suppletie-eligibility against the statutory
  €1.000 grens (verified against belastingdienst.nl), stamps an 8-week
  filing deadline once exceeded, and compiles a companion **draft** GL
  correction posting — closing the gap where the already-landed
  `VatCorrection` register + REQ-VBTW-009 had no code path that ever
  created one.
- Time & expense invoice intake (`time-expense-invoice-intake`) — new
  authenticated, idempotent `POST /apps/shillinq/api/billing/time-intake`
  ingress endpoint that accepts a batch of externally-approved time entries
  from another Conduction app (pipelinq's `time-billing-handoff-emit`
  change) and materialises them into one draft `BillableInvoice` (T&M),
  unblocking pipelinq's invoicing capability from `blocked-on-prereq`:
  - New `BillingIntakeController::timeIntake()` — server-resolved
    administration + personId (ADR-005), never a client-supplied
    `administrationId`.
  - New `TimeIntakeService::ingest()` — validates the batch, materialises
    `UrenRegistratie` rows stamped with `externalId`/`sourceApp`/
    `sourceBatchId`, and delegates invoice construction to the existing,
    unmodified `InvoiceGenerationService::draftInvoice()`.
  - Idempotency: replaying the same `batchId` returns `duplicated: true`;
    a `batchId` reused with a different payload returns `409`; a
    cross-batch duplicate `externalId` returns `422`.
  - New `TimeIntakeBatch` schema + `externalId`/`sourceApp`/`sourceBatchId`
    provenance fields on `UrenRegistratie`, shipped as a `register.d`
    fragment (`lib/Settings/register.d/time-expense-invoice-intake.json`)
    per ADR-037 — the canonical register is untouched.
  - PHPUnit coverage: `tests/Unit/Service/TimeIntakeServiceTest.php`,
    `tests/Unit/Controller/BillingIntakeControllerTest.php`.
- Waterschappen BBV variant capstone (chain
  `bookkeeping-waterschappen-bbv-variant` member 12 of 12 — docs +
  quality):
  - **Developer + admin guide** `docs/Technical/waterschappen-bbv-variant.md`
    — capability scope, component table per chain slice, data-flow
    diagram, configuring programmes + mappings, dashboard widget
    catalogue, audit-export usage, extension recipes.
  - **README snippet** describing the BBV variant scope and pointing at
    the technical guide.
  - **Deduplication check (ADR-012)** — verified no second
    GL-account-linkage, compliance dashboard, budget-mapping UI, or
    aggregation implementation exists in Shillinq; `BBVProgramme` and
    `BudgetBBVMapping` are the sole register-d schemas defining the
    surface.
  - **Quality + Hydra gates** — `composer check:strict`,
    `npm run lint`, SPDX header on every new file's main docblock,
    translation-key consistency, and the full Hydra mechanical gate
    suite (route-auth, semantic-auth, nc-input-labels,
    modal-isolation, and the rest) at zero findings.
- Pipelinq customer-profile integration capstone (chain
  `bookings-pipelinq-customer-bridge` member 11 of 11):
  - **Admin guide** `docs/Integrations/pipelinq-admin.md` — endpoint +
    token setup, "Test Connection" outcomes, observability series,
    recommended alerts (circuit-breaker open, dead-letter growth, auth
    rejected, contact error rate), troubleshooting walk-through, safe
    disable.
  - **Developer guide** `docs/Integrations/pipelinq-architecture.md` —
    component table per chain slice, contact-read + timeline-publish
    sequence diagrams, transport / cache / circuit-breaker / async-retry
    architecture, ADR-006 structured-logging contract (DEBUG / INFO /
    WARNING / ERROR triggers), Prometheus series catalogue, extension
    recipes.
  - **Observability surface** — `CustomerBridgeMetricsService`
    aggregates counters (contact success / fallback / cache hit / stale
    served, timeline publish success / deferred, retry attempts,
    permanent failures tagged `auth` / `dead_letter`) and gauges (retry
    depth max, dead-letter count, circuit-breaker state) in `ICache`.
    Exposed via the existing admin-gated `GET /api/metrics` JSON
    endpoint (new `pipelinq:` block) and a new
    `GET /api/metrics/pipelinq` Prometheus exposition endpoint.
  - **ERROR-level logging** for the two ADR-006 "needs human attention"
    cases on the adapter: HTTP 401 (token rejected — admin must rotate)
    and retry-budget exhaustion (request abandoned). Both increment the
    permanent-failure counter so a dashboard can alert on either signal.
  - Metrics taps in `PipelinqContactAdapter`,
    `BookingCreatedTimelinePublishListener`, and
    `LoggingTimelineRetryQueue` — every dependency is nullable so the
    upgrade is a no-op for any caller that has not yet wired the
    metrics service.

### Changed
- Schema-level titles authored in English (`schema-level-titles`) —
  re-authored 31 Dutch `components.schemas.<name>.title` values in
  `shillinq_register.json` (the entity display name, distinct from the
  254 property titles already translated) to English, e.g.
  `RetentionRule` (`"Bewaartermijn"` → `"Retention period"`),
  `VatReturn` (`"BTW-aangifte"` → `"VAT return"`), `Voorziening`
  (`"Voorziening"` → `"Provision"`). Dutch display is carried via new
  `l10n/nl.json` keys; `l10n/en.json` carries the identity mapping. No
  schema keys, property titles, enums, or descriptions were touched.

### Fixed
- A stock movement is booked to the ledger once. Posting the same sale
  dispatch, goods receipt line or count-variance move again finds the
  transaction it already wrote and adds nothing (`inventory-single-posting-path`).
  The unused `InventoryPostingGuard` is removed.
- A provider capture of a payment request on an object booked nothing live:
  the receipt was saved as a GLTransaction with inline lines, which the
  register refuses (`lines` holds GLLine uuids). It is now a JournalEntry
  posted through `postDirect`, and a refused posting leaves the request in
  `captured_unapplied` with the reason.
- Posting to the ledger works end to end (`ledger-posting-path`, #516).
  A balanced entry now posts from the general ledger page. Before, the
  ledger rules refused every post, because a draft has no lock, retention
  date, integrity flag or audit-trail entry. The post now sets those
  fields itself: locked, kept until 31 December ten years on, and the
  posting user on the audit trail. Journal entries, sales invoices and
  purchase invoices post the same way.
- Allocation rules run when a transaction posts. The three seeded rules
  arrive paused. Only one runs per posting: "Facility cost
  fixed-percentage split" (accounts 4800 to 4899), once you set it
  active. The other two run monthly.
- Two postings are gone because another path already books them.
  `StockMove.post` and `Payroll.issue` no longer declare a posting, and
  the three `InventoryValuation` posting transitions (`postCOGS`,
  `postReceipt`, `postVariance`) are removed. Stock issues are booked
  per stock move. Goods receipts and count variances are not booked to
  the ledger yet.
- Expense claims still cannot post: their account mapping arrives with
  `expenses-category-mapping`, and the post is refused by name until then.
- Register-config log noise on every OpenRegister config import
  (`fix-log-noise-schemas`):
  - All six `x-openregister-widgets` annotations used custom widget types
    (`stats-block`, `progress-with-state`, `utilisation-chart`,
    `state-with-actions`, `line-with-threshold`) rejected by OpenRegister's
    `WidgetAnnotationValidator`, and none carried the required `dataSource`
    object. Mapped to supported types (`stats`, `chart`, `tile`) and added
    `dataSource` objects with the client-side `statistics` mode
    (`nearing-retention`, `korStatus`, `utilisatieWidget`,
    `urencriteriumTracker`, `depositStatus`, `schatkistPosition`).
  - `StandardsPolicy` fragment
    (`register.d/add-shillinq-accounting-standards-policy.json`) was missing
    the mandatory `slug`, so the fragment was skipped on every import.
  - Removed the retired `KostenDrager` tombstone from
    `register.d/add-shillinq-audit-trail.json` — it merged into the config as
    a slug-less schema fragment and errored on every import (the schema was
    folded into `AnalyticalDimension(dimensionType=cost-object)` per
    REQ-ADIM-201).
  - `ThreeWayMatch.divergenceDetails.items` `expected`/`actual` properties had
    no `type` (rejected by OpenRegister's `PropertyValidatorHandler`); now
    `string`.
  - Dropped the invalid `"format": "float"` from three `number` properties in
    `shillinq_register.json` (`BankStatement.amount`,
    `MatchingRule.confidenceScore`, `ReconciliationMatch.confidence`).
  - Declared the missing `RJ270Stage` schema as a new ADR-037 fragment
    (`register.d/add-shillinq-rj270-stages.json`) —
    `SettingsService::seedRj270Stages()` had been seeding into a schema that
    was never declared, so every `InitializeSettings` run logged
    "Shillinq: RJ-270 stages seeding failed".

## [0.1.4] - 2026-05-31

### Added
- Reverse-spec `app-administration`: captured and annotated the observed
  application-administration surface (settings read/write, forced register
  re-import, public health endpoint, admin-only metrics endpoint, generic
  OpenRegister object store) against REQ-Admin-001 through REQ-Admin-005
  (ADR-003 retrofit; no runtime code modified).
