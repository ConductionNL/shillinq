# Tasks: fees-payments-and-the-contract-register

## 1. The fee and its source

- [x] 1.1 Add `legalBasis` (regulation identifier, article, effective date) to `feeSchedule` and refuse an entry without it.
- [x] 1.2 Carry the basis onto every request raised from the schedule.
- [x] 1.3 Show the basis beside the amount in the administration screen. Done 9 Oct 2026: Government > Fee schedules (`src/manifest.d/fee-schedules.json`), regulation, article and date in force right after the amount; tests/vitest/feeSchedulePage.spec.js.
- [x] 1.4 PHPUnit on the refusal and on the carry-over.

## 2. The fee per channel

- [x] 2.1 Replace the single amount with `amounts[{intakeChannel, amount, currency}]`, migrating existing entries to a default.
- [x] 2.2 Resolve a lookup by channel, then by default.
- [x] 2.3 Refuse a schedule with neither a matching channel nor a default.
- [x] 2.4 PHPUnit on all three paths, including the migration.

## 3. The manual settlement

- [x] 3.1 Add the `settlement` append to `PaymentRequest` with method, amount, reference, actor, time and reason.
- [x] 3.2 Derive the reported state from the provider state and the settlements, and report an overpayment explicitly.
- [x] 3.3 Gate the append behind the payment administration right.
- [x] 3.4 PHPUnit on the derivation, the overpayment case and the 403.
- [x] 3.5 Derive in whole cents, and report that the sum could not be done rather than a due of zero when an amount cannot be read.
- [x] 3.6 Refuse a settlement that omits its amount against a request whose own amount cannot be read.

## 4. The provider submission

- [x] 4.1 Agree the batch submission capability with the integriq lane and record the per line result shape. Built as integriq `payment-batch-submission` (REQ-LPP-011, integriq#4153): the typed command `PaymentBatchRequestedEvent` takes `batchRef`, `debtorIban`, `executionDate`, `lines[]` of `{lineRef, amount{value, currency}, creditorName, creditorIban, creditorBic?, remittanceInformation?, endToEndId?}` and an optional `sourceSlug`, and answers `{providerBatchId, provider, dormant, lines[]}` with one `{lineRef, providerPaymentId, status: accepted|refused, reason}` per submitted line, or a refusal (`invalid`, `no-source`, `unsupported`, `provider-error`). Shillinq's side: `IntegriqPaymentBatchAdapter` (verbatim event stubs under tests/stubs/Integriq); `IntegriqPaymentBatchAdapterTest`. Only integriq's `log` sandbox binding has the batch method today; Mollie refuses it as `unsupported`; a real bank binding is integriq task 4 there.
- [x] 4.2 Submit an approved run through `live-payment-providers` and store the provider identifier and status per line. `PaymentRunProviderSubmission` behind `POST /api/v1/payment-runs/{id}/submit` (`PaymentRunSubmissionController`): the run must pass the export's own checks (`PaymentRunReadiness`, extracted from `PaymentRunExportService`) and the export transition's `PaymentRunDuplicateGuard` before anything is sent; each line goes under its pain.001 EndToEndId (`<runNumber>-<line>`), so CAMT.053 reconciliation matches either route; the results land in the new read-only `PaymentRun.providerSubmission` (schema 0.5.0), not on the lines (frozen from approval), and the run moves to exported. A log-provider batch is refused unless Sandbox payments is on. Tests: `PaymentRunProviderSubmissionTest::testABatchOfPaymentsGoesToTheProvider`, `PaymentRunSubmissionControllerTest`, `PaymentRunStoreTest`.
  - On the run's page (board ShPaymentRun): a "Pay via bank" ("Betalen via bank") header action beside "Export to bank", posting to the submit route while the run is approved (`src/manifest.d/bookkeeping-accounts-payable-core.json`; `tests/vitest/paymentRunPayViaBank.spec.js`). The board's pixel check is the live pass's.
- [x] 4.3 Refuse a second submission, naming the first. `already-submitted` with the first batch id, time and submitter (409). Test: `PaymentRunProviderSubmissionTest::testARunCannotBeSubmittedTwice`.
- [x] 4.4 Report refused lines with the provider's reason, leaving the rest accepted. Every line refused leaves the run approved (nothing left the administration, the bank file can still be made). Tests: `PaymentRunProviderSubmissionTest::testARefusedLineIsNamed`, `::testEveryLineRefusedLeavesTheRunApproved`.
- [x] 4.5 Keep the pain.001.001.03 export working, with a regression test. The export now asks the shared `PaymentRunReadiness`; its suite still passes unchanged (`PaymentRunExportServiceTest::testApprovedRunExportsAndTransitions` renders pain.001 + CSV and transitions; the draft, missing-IBAN, changed-after-approval and blocked-line refusals run through the extracted checks), with `SepaPain001GeneratorTest`/`SepaPain001GoldenTest` untouched.

## 5. The contract and its cases

- [x] 5.1 Add `linkedObjects` to `Contract`, after `contracts-single-home` lands.
- [x] 5.2 Compute `incurredCost` in a scheduled job and stamp it with the computation time.
- [x] 5.3 Recompute on unlink without touching the linked object.
- [x] 5.4 PHPUnit on the roll-up and on the unlink.
- [x] 5.5 Count the links that cannot be priced, mark the total incomplete, and withhold the remaining value rather than deriving it from a floor.

## 6. The contract leaf

- [x] 6.1 Expose term, counterparty, status and remaining value through the leaf.
- [x] 6.2 Return not found for a contract the reader may not see, with no partial fields.
- [x] 6.3 PHPUnit on the permission path, using a reader who must be refused.

## 7. Handover

- [x] 7.1 Give the dossiq lane its half: a case type declaring a fee and its charged channels, a case naming its contract, and the payment state read from shillinq. Taken and shipped by dossiq `fees-and-payments-on-the-case` (archived 2026-10-07): dossiq `financial-integration` REQ-FEE-01 consumes this schedule per channel instead of restating amounts (scenario "the balie and the portal cost different amounts"), REQ-FEE-02 reads the payment state from shillinq as a projection that reads stale rather than paid, REQ-FEE-05 lets a case name its contract here without copying its term or costs.
- [x] 7.2 Confirm with the portaliq lane that the checkout still fits a channel-dependent amount.
  - Found 29 Nov (help-dossiq-1): portaliq's checkout (`PortalFee`, archived `intake-pay-on-submit` T03) charges the case type's fee declaration, or the published form's own fee, read on the server; it does not read this schedule's `portal` amount. Whether that declaration is filled from the schedule's portal amount, so the portal and the raised payment request cannot differ, is the portaliq lane's to confirm (FINISH-ORDER decision 29 Nov 20:27Z keeps the case type's fee as the portal default).
  - Settled 30 Nov (helper-shillinq-2): the checkout fits once the schedule decides the amount. portaliq forwards `portalFee.amount` (or the form's fee or variant price) to dossiq's pay action, and dossiq raised it in shillinq as sent, so a schedule's `portal` amount was never read. Shillinq's payment leaf now prices a `leges` request that names its `intakeChannel` from the published schedule for that channel (`PaymentRequestLeafProvider::withScheduledLeges`, PHPUnit in `PaymentRequestLeafProviderTest`); without a schedule the caller's amount stands, the case type's fee as portal default. dossiq's pay action sends `intakeChannel: portal` (dossiq `PortalFeePayment::requestOf`). Nothing changes in portaliq.
- [x] 7.3 Tick this change in `competitor-parity-2026-09/tasks.md` when it archives. Ticked there (1.3, and 2.3 by 7.2) in the archiving PR.
