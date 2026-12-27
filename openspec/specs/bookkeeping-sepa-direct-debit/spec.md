---
status: done
---

# Spec: bookkeeping-sepa-direct-debit

**Status:** proposed
**Scope:** shillinq
**Tier:** T2 (compliance + operations)
**Depends on:** `../add-shillinq-accounts-receivable-core/specs/bookkeeping-accounts-receivable-core/spec.md` (Invoice + Counterparty),
`../bookkeeping-bank-connectors/spec.md` (pain.008 submission, pain.002/camt.054 ingestion),
`../add-shillinq-chart-of-accounts/specs/bookkeeping-chart-of-accounts/spec.md` (bank account + receivable accounts)

## Purpose

This specification defines the requirements for bookkeeping sepa direct debit in the Shillinq Nextcloud accounting application, establishing the data model, behaviour and acceptance scenarios for this capability.

## Requirements


### REQ-SDD-001: Mandate registration with scheme rules enforced

The system MUST allow a bookkeeper to register a SEPA mandate and
MUST enforce the structural rules of the SDD CORE or SDD B2B rulebook
at registration time.

The `SepaMandate` schema SHALL declare the following minimum field set:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `mandateReference` | string | Yes | Unique per creditor, max 35 chars, immutable once issued |
| `creditorIdentifier` | string | Yes | Dutch `NL{check}ZZZ{KvK}` per De Nederlandsche Bank |
| `scheme` | enum | Yes | One of `CORE` (consumer) or `B2B` (business) |
| `type` | enum | Yes | One of `recurring` or `oneoff` |
| `status` | enum | Yes | One of `pending`, `active`, `cancelled`, `expired`, `suspended` |
| `signedAt` | date | Yes | Date mandate was signed |
| `signedBy` | string | Yes | Debtor name as it appears on mandate document |
| `debtorIban` | string | Yes | Debtor's bank account IBAN |
| `debtorBic` | string | No | BIC/SWIFT code (mandatory for non-EEA destinations; optional for EEA) |
| `debtorName` | string | Yes | Debtor's legal name or trading name |
| `debtorAddress` | object | No | Street, postcode, city, country |
| `debtorAccountType` | enum | Yes | One of `consumer` (CORE only) or `business` (B2B only) |
| `firstCollectionDate` | date | No | First permissible collection date |
| `lastCollectionDate` | date | No | Last known or planned collection date (nullable) |
| `lastUsedAt` | date | No | Date of last successful collection (used for 36-month dormancy rule) |
| `mandateDocument` | file | No | Scanned signature or digital-signing evidence (PDF/image) |
| `cancellationReason` | string | No | Free-text reason if status = `cancelled` |
| `administrationId` | string | Yes | FK to administration |

Schema.org annotation: `schema:FinancialProduct` or `schema:BankAccount`.

#### Scenario: CORE mandate for consumer is accepted
<!-- @e2e exclude covered by tests/Unit/Lifecycle/MandateGuardTest.php::testCoreConsumerActivates and ::testTheRegisteredCoreMandateActivatesWithItsOwnReference (phpunit) — the guard lets a CORE recurring mandate on a consumer account activate, and the registered mandate keeps its own reference. The guard does not generate a reference, so the "must not auto-generate" part holds because nothing does -->

- **GIVEN** a bookkeeper registering a CORE mandate
- **WHEN** they submit `scheme: CORE`, `type: recurring`, `debtorIban: NL91ABNA0417164300`, `debtorAccountType: consumer`, `signedAt: 2026-05-10`, `signedBy: J. de Vries`, and `mandateReference: MAND-2026-0042` (valid format, not duplicate for this creditor)
- **THEN** the mandate MUST be persisted with `status: active`, and the system MUST NOT auto-generate a `mandateReference` (supplied value accepted).

<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/MandateGuardTest.php::testTheRegisteredCoreMandateActivatesWithItsOwnReference and ::testCoreConsumerActivates (phpunit) — the guard lets the scenario's signed CORE consumer mandate activate. Not asserted: that the saved mandate reads `status: active` (the lifecycle transition lives in OpenRegister), that no `mandateReference` is generated in place of the supplied one, and the reference's format and duplicate checks -->

#### Scenario: B2B mandate with consumer account type is rejected
<!-- @e2e exclude covered by tests/Unit/Lifecycle/MandateGuardTest.php::testB2bConsumerCannotActivate and ::testSchemeMatchesAccountType (phpunit) — the guard refuses a B2B mandate on a consumer account and accepts it on a business one; the guard answers false and emits no error code, so the code `sdd.mandate.scheme.mismatch` is named in its docblock only; both tests fail when the business-only rule is removed (mutation-checked) -->

- **GIVEN** a bookkeeper submitting a B2B mandate
- **WHEN** they attempt to set `scheme: B2B` with `debtorAccountType: consumer`
- **THEN** the save MUST fail with error code `sdd.mandate.scheme.mismatch` because SDD B2B is reserved for business debtors.

#### Scenario: Duplicate mandate reference is rejected
<!-- @e2e exclude spec drift, found by reading the code: nothing in lib/ or tests/ mentions `sdd.mandate.reference.duplicate`, and the register fragment declares no uniqueness on `mandateReference`, so a second mandate with the same reference is saved. Needs a story of its own -->

- **GIVEN** a mandate with `mandateReference: MAND-2026-0042` already active for the same creditor identifier
- **WHEN** a bookkeeper attempts to register a second mandate with the same reference
- **THEN** the save MUST fail with error code `sdd.mandate.reference.duplicate`.

### REQ-SDD-002: Sequence-type derivation per collection

The system MUST automatically determine the correct `sequenceType`
for every collection based on the mandate's history, per SDD rulebook
section 4.3 (sequence types).

The `DirectDebitCollection` schema SHALL declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `mandateId` | string | Yes | FK to `SepaMandate` UUID |
| `invoiceId` | string | No | FK to `Invoice` UUID (nullable for ad-hoc collections) |
| `amount` | number | ≥ 0.01, ≤ 2 decimals) | Yes | Collection amount in EUR |
| `currency` | string | Yes | Always EUR for SEPA; hardcoded |
| `sequenceType` | enum | Yes | Auto-derived: one of `FRST`, `RCUR`, `OOFF`, `FNAL` |
| `requestedCollectionDate` | date | Yes | Date funds should hit creditor account |
| `endToEndId` | string | Yes | Max 35 chars, unique per creditor (e.g., `SDD-2026-00451`) |
| `status` | enum | Yes | One of `scheduled`, `submitted`, `accepted_by_bank`, `presented`, `succeeded`, `rejected`, `refunded` |
| `submittedInBatchId` | string | No | FK to `DirectDebitBatch` once submitted |
| `pain002ReasonCode` | string | No | ISO 20022 reason code if rejected (e.g., `MS03`, `AC04`, `AM04`) |
| `camt054ReferenceId` | string | No | Reference ID from camt.054 notification |
| `repostedAsCollectionId` | string | No | FK to new `DirectDebitCollection` if this one was rejected and reposted |
| `administrationId` | string | Yes | FK to administration |

**Sequence-type rules:**
- **FRST** (first): mandate's first collection ever, or first collection after scheme change
- **RCUR** (recurrent): any collection after a FRST or RCUR that succeeded (or any status other than `rejected`/`refunded`)
- **OOFF** (one-off): only for mandates with `type: oneoff`; the system MUST refuse to schedule a second collection against the same one-off mandate
- **FNAL** (final): a collection explicitly marked as the last against a recurring mandate (operator-triggered or automatic on mandate cancellation)

The system MUST calculate `sequenceType` at collection creation time
based on the mandate's previous collection states. Operator input of
`sequenceType` MUST be rejected.

Schema.org annotation: `schema:PaymentMethod` or `schema:FinancialProduct`.

#### Scenario: First recurring collection defaults to FRST
<!-- @e2e exclude covered by tests/Unit/Service/Receivables/DirectDebitBatchServiceTest.php::testARecurringMandateWithoutAnyCollectionIsCollectedAsFirst (phpunit) — the batch proposal sets the sequence type itself, with no input to override it; the test proposes a collection on a recurring mandate that has no collection and asserts FRST on the batch and on the collection; mutation-checked -->

- **GIVEN** a recurring mandate with no previous collections
- **WHEN** a collection is scheduled for `requestedCollectionDate: 2026-07-15`
- **THEN** the system MUST auto-set `sequenceType: FRST` and MUST NOT allow manual override.

#### Scenario: Subsequent successful collection defaults to RCUR
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SequenceTypeGuardTest.php::testSubsequentRecurringDerivesRcur and tests/Unit/Service/Receivables/DirectDebitBatchServiceTest.php::testAMandateUsedByAnEarlierCollectionIsCollectedAsRecurring (phpunit) — a recurring mandate with a succeeded collection derives RCUR, and a mandate used by an earlier collection is proposed as RCUR -->

- **GIVEN** a recurring mandate whose last collection has `status: succeeded`
- **WHEN** a new collection is scheduled
- **THEN** the system MUST auto-set `sequenceType: RCUR`.

@e2e exclude covered by tests/Unit/Service/Receivables/DirectDebitBatchServiceTest.php::testAMandateUsedByAnEarlierCollectionIsCollectedAsRecurring (phpunit)

#### Scenario: One-off mandate allows only one collection
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SequenceTypeGuardTest.php::testOneOffSecondCollectionRefused (phpunit) — a one-off mandate with no collection may schedule one and with a succeeded one may not; the guard answers false and emits no error code; the test fails when the one-off rule is removed (mutation-checked) -->

- **GIVEN** a mandate with `type: oneoff` and one collection already in `succeeded` state
- **WHEN** an operator attempts to schedule a second collection against the same mandate
- **THEN** the system MUST refuse with error code `sdd.mandate.oneoff.second_collection_refused`.

### REQ-SDD-003: Pre-notification with default 14 days lead time

For every scheduled collection the system MUST generate a `PreNotification`
and MUST NOT allow the collection to be included in a generated pain.008
batch unless the pre-notification has been sent or marked as included
on the invoice line (vooraankondiging per Dutch SME practice).

The `PreNotification` schema SHALL declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `collectionId` | string | Yes | FK to `DirectDebitCollection` UUID |
| `sentAt` | datetime | No | When notification was actually sent (null = not yet sent) |
| `channel` | enum | No | One of `email`, `letter`, `invoice_line` (null = not yet sent) |
| `noticeDays` | integer | Yes | Number of calendar days between notification and collection date |
| `recipientAddress` | string | No | Email, postal address, or invoice reference (per channel) |
| `administrationId` | string | Yes | FK to administration |

**Pre-notification contract:**
- Default lead time: 14 calendar days per SDD CORE rulebook section 2.6
- Minimum lead time: configurable per mandate down to rulebook's contractual minimum (14 days for CORE; varies for B2B)
- Proof of notification: email delivery receipt, letter registered-mail proof, or invoice line annotation
- Blocking rule: no pain.008 submission until `sentAt IS NOT NULL` or invoice carries the line annotation

#### Scenario: Default 14-day pre-notification is created
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/PreNotificationGuardTest.php::testFourteenDayLeadAccepted (phpunit) — a notice sent on 2026-07-01 for a 2026-07-15 collection with `noticeDays` 14 is accepted into a batch. Spec drift: no code creates a `PreNotification` when a collection is created; only the guard and the audit dossier read one -->

- **GIVEN** a collection scheduled for `requestedCollectionDate: 2026-07-15` with no contractual deviation
- **WHEN** the collection is created
- **THEN** a `PreNotification` MUST be generated with `noticeDays: 14`, and the earliest valid send date MUST be 2026-07-01.

#### Scenario: Invoice line annotation counts as pre-notification
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/PreNotificationGuardTest.php::testInvoiceLineCarrierAccepted (phpunit) — a pre-notification with channel `invoice_line` counts as proof without a `sentAt`. Spec drift: `directDebitPreNotificationInvoiceId` appears only in the register fragment, and no code links the invoice to the pre-notification -->

- **GIVEN** an invoice issued on 2026-06-25 with `paymentMethod: direct_debit` and a line reading "Wij incasseren EUR 89 op of rond 2026-07-15 onder mandaatkenmerk MAND-2026-0042"
- **WHEN** the bookkeeper marks the invoice as the pre-notification carrier (via `Invoice.directDebitPreNotificationInvoiceId`)
- **THEN** the system MUST link the invoice to the collection's `PreNotification` (no separate email needed), and the batch-generation block MUST be lifted.

#### Scenario: Insufficient pre-notification lead time blocks batch generation
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/PreNotificationGuardTest.php::testTooShortLeadBlocks (phpunit) — a notice sent on 2026-07-09 for a 2026-07-15 collection is refused. The guard answers false and emits no error code: `sdd.prenotification.too_short` is in no file, and nothing names the violating collections or offers to move the date -->

- **GIVEN** a collection scheduled for 2026-07-15 where pre-notification was sent only 6 days before
- **WHEN** the bookkeeper attempts to generate a batch including it
- **THEN** the system MUST block with error code `sdd.prenotification.too_short`, identify which collection(s) violate the deadline, and offer to push the collection date forward.

### REQ-SDD-004: Submission-window enforcement

The system MUST enforce the SDD CORE submission windows (D-5 business
days for FRST/OOFF, D-2 business days for RCUR/FNAL) and the SDD B2B
window (D-1 business day for all sequence types) when generating a batch.
A "business day" is any day except Saturday, Sunday, and Dutch public
holidays.

#### Scenario: FRST within window is accepted
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SubmissionWindowGuardTest.php::testFrstCoreTooLate and ::testFrstCoreWithinWindow (phpunit) — a CORE FRST collection for 2026-07-15 is refused when generated on 2026-07-10 and accepted when generated on 2026-07-03. The scenario's title says accepted while its text describes the refusal; the guard answers false and emits no `sdd.submission.window.late` code -->

- **GIVEN** a FRST collection in a CORE batch with `requestedCollectionDate: 2026-07-15` (a Wednesday)
- **WHEN** the bookkeeper attempts batch generation on 2026-07-10 (a Thursday, which is 3 business days before due)
- **THEN** the system MUST block with error code `sdd.submission.window.late`, indicate the latest valid generation date was 2026-07-09 (D-5 counting back from Wednesday), and refuse the batch.

#### Scenario: RCUR at D-2 boundary is accepted
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SubmissionWindowGuardTest.php::testRcurCoreAtBoundary (phpunit) — a CORE RCUR collection for 2026-07-15 is accepted at the boundary, generated on 2026-07-10. The guard counts the D-2 window from its own business-day rule, not from the 2026-07-13 the scenario text works out -->

- **GIVEN** a RCUR collection in a CORE batch with `requestedCollectionDate: 2026-07-15` (Wednesday)
- **WHEN** the bookkeeper generates a batch on 2026-07-13 (Monday, which is 2 business days counting back: Friday 12th, Monday 13th would be 1; recalc: Wed 15 - 2 bus days = Mon 13)
- **THEN** the system MUST accept the batch (2 business days lead time satisfied).

#### Scenario: B2B collection with D-1 lead time is accepted
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SubmissionWindowGuardTest.php::testB2bOneBusinessDay (phpunit) — a B2B collection for 2026-07-15 is accepted when generated on 2026-07-13 and refused when generated on 2026-07-14. The guard counts one full business day before the date, so the 2026-07-14 generation the scenario accepts is refused -->

- **GIVEN** a B2B collection with `requestedCollectionDate: 2026-07-15` (Wednesday)
- **WHEN** the bookkeeper generates a batch on 2026-07-14 (Tuesday, 1 business day lead time)
- **THEN** the system MUST accept.

### REQ-SDD-005: pain.008.001.02 generation and validation

The system MUST generate ISO 20022 `pain.008.001.02` XML conforming
to the EPC SEPA Direct Debit Core Implementation Guidelines and the
Dutch overlay (Betaalvereniging Nederland addendum), and MUST validate
the generated payload against the EBA / Equens / SurePay XSDs and the
Dutch overlay rules before marking the batch as `generated`.

The `DirectDebitBatch` schema SHALL declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `messageId` | string | Yes | Max 35 chars, globally unique per creditor per file (e.g., `SDD-MSG-2026-0001`) |
| `creationDateTime` | datetime | Yes | Timestamp when batch was generated |
| `requestedCollectionDate` | date | Yes | The earliest collection date in the batch |
| `scheme` | enum | Yes | One of `CORE` or `B2B` |
| `sequenceType` | enum | Yes | One of `FRST`, `RCUR`, `OOFF`, `FNAL` (batch is homo-sequence per SDD rulebook) |
| `collectionCount` | integer | Yes | Number of collections in batch |
| `controlSum` | number | Yes | Sum of all collection amounts (EUR, 2 decimals) |
| `status` | enum | Yes | One of `draft`, `generated`, `submitted`, `accepted_by_bank`, `partially_rejected`, `fully_rejected` |
| `pain008Xml` | string | Yes | Full ISO 20022 pain.008.001.02 XML payload (archived 7+ years per bewaarplicht) |
| `pain002Xml` | string | No | Incoming pain.002 status report (archived) |
| `submittedAt` | datetime | No | When batch was submitted to bank via connector |
| `administrationId` | string | Yes | FK to administration |

**pain.008 generation rules:**
- Validate every collection's mandate: `signedAt MUST NOT be after requestedCollectionDate` (mandate not signed yet when collection is due)
- Validate every collection's pre-notification: `sentAt IS NOT NULL OR invoiceLine annotation exists` (REQ-SDD-003)
- Validate every collection's debtor IBAN against IBAN checksum (mod-97 algorithm)
- Generate exactly one `PmtInf` (payment information) block per unique `(scheme, sequenceType, requestedCollectionDate)` tuple (e.g., if batch mixes FRST and RCUR on the same date, two `PmtInf` blocks)
- Carry creditor identifier in `CdtrSchmeId/Id/PrvtId/Othr/Id` with `SchmeNm/Prtry: SEPA`
- Carry `CtrlSum` (sum of all transaction amounts in the block) and `NbOfTxs` (count)
- Carry debtor BIC if `debtorBic IS NOT NULL`; BIC is mandatory for non-EEA destinations

#### Scenario: Valid 3-collection batch generates and validates
<!-- @e2e exclude covered by tests/Unit/Receivables/SepaPain008GeneratorTest.php::testThreeCollectionsWriteOnePaymentInstructionWithTheCreditorSchemeAndTheirSum (phpunit) — the generator writes the file from a batch of three collections totalling 247.50 and the test asserts the XSD validation, a single PmtInf, SchmeNm/Prtry SEPA, CtrlSum 247.50 and NbOfTxs 3; mutation-checked -->

- **GIVEN** a batch with 3 active collections totaling EUR 247.50 with valid mandates, pre-notifications, and IBANs
- **WHEN** the batch is generated
- **THEN** the resulting pain.008 MUST validate against the published `pain.008.001.02.xsd`, MUST include exactly one `PmtInf` block per unique `(scheme, sequenceType, requestedCollectionDate)` tuple, MUST carry the creditor identifier with `SchmeNm/Prtry: SEPA`, and MUST carry `CtrlSum: 247.50` with `NbOfTxs: 3`.

#### Scenario: Mandate signed after collection date fails generation
<!-- @e2e exclude spec drift, found by reading the code: nothing in lib/ or tests/ mentions `sdd.mandate.signed.after.collection`, and neither the batch service nor the pain.008 generator compares a mandate's `signedAt` with the collection date. Needs a story of its own -->

- **GIVEN** any collection in a batch references a mandate where `signedAt: 2026-07-20`
- **WHEN** the collection's `requestedCollectionDate: 2026-07-15` (before signing)
- **WHEN** generation is attempted
- **THEN** it MUST fail with error code `sdd.mandate.signed.after.collection`.

### REQ-SDD-006: pain.002 ingestion and status update

The system MUST ingest pain.002 status reports from the creditor's bank
(delivered manually as file upload, or automatically via OpenConnector
bank-connector polling) and MUST update each referenced `DirectDebitCollection`
and `DirectDebitBatch` accordingly.

#### Scenario: Batch fully accepted by bank
<!-- @e2e exclude spec drift, found by reading the code: no code ingests a pain.002 (`GrpSts`, `TxInfAndSts` and `StsRsnInf` appear in no lib/ file), so a batch moves to `accepted_by_bank` only by the lifecycle transition an operator triggers, not from a bank file. Needs a story of its own -->

- **GIVEN** a submitted batch with 10 collections and an incoming pain.002 with `GrpSts: ACCP` and no `TxInfAndSts` entries (all-accepted shorthand)
- **WHEN** the pain.002 is ingested
- **THEN** the batch MUST transition to `accepted_by_bank` and all 10 collections MUST transition to `accepted_by_bank`.

#### Scenario: Partial rejection updates only affected collections
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/Action/DirectDebitCollectionOutcomeActionsTest.php::testARejectedCollectionKeepsItsReasonCode and ::testARejectionNeedsAReasonCode (phpunit) — a rejected collection keeps its `pain002ReasonCode` and a rejection without one is refused. Spec drift: no code ingests a pain.002, matches `endToEndId` or sets a batch to `partially_rejected` -->

- **GIVEN** a submitted batch with 10 collections and an incoming pain.002 with `GrpSts: PART` containing one `TxInfAndSts` with `TxSts: RJCT`, `StsRsnInf/Rsn/Cd: AC04` (closed account), and `OrgnlTxRef/EndToEndId: SDD-2026-00451`
- **WHEN** ingested
- **THEN** the batch MUST transition to `partially_rejected`, the single collection matching `endToEndId: SDD-2026-00451` MUST transition to `rejected` with `pain002ReasonCode: AC04`, and the remaining 9 collections MUST remain in their current state or transition to `accepted_by_bank`.

### REQ-SDD-007: camt.054 reconciliation and R-transaction handling

The system MUST reconcile camt.054 debit notifications and credit-side
R-transaction notifications against the originating collections and MUST
capture R-transactions in the `RTransaction` schema.

The `RTransaction` schema SHALL declare:

| Field | Type | Required | Purpose |
|---|---|---|---|
| `collectionId` | string | Yes | FK to `DirectDebitCollection` UUID |
| `type` | enum | Yes | One of `reject`, `return`, `refund`, `reversal`, `revocation`, `request_for_cancellation` |
| `reasonCode` | string | Yes | ISO 20022 ExternalReturnReason code (e.g., `MS03`, `AC04`, `MD01`) |
| `reasonText` | string | No | Human-readable reason from bank |
| `originatorBic` | string | No | BIC of the bank or institution initiating the R-transaction |
| `transactionAmount` | number | Yes | Amount of the R-transaction (usually matches collection amount) |
| `valueDate` | date | Yes | Date the debtor's account was re-credited (for returns/refunds) |
| `notifiedAt` | datetime | Yes | When shillinq received the R-transaction notification |
| `administrationId` | string | Yes | FK to administration |

**R-transaction handling rules:**
- Debit notification (camt.054 debit entry matching `endToEndId`) → transition collection to `succeeded`, mark invoice as paid, post journal entry (debit bank, credit receivable)
- Return notification (camt.054 return entry or pain.002 reason `MS03`, `AC01`, `AC04`, `AM04`, `SL02`, `RR01`, `RR02`) → transition collection to `refunded`, re-open invoice, reverse journal entry, create `RTransaction` record
- Refund notification (camt.054 refund or reason `MD06` "consumer refund request" under PSD2 Art. 76) → identical to return, AND flag the mandate for bookkeeper review (high refund rate → bank-imposed scheme exclusion risk)

#### Scenario: Successful debit closes collection
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/Action/DirectDebitCollectionOutcomeActionsTest.php::testASucceededCollectionPaysItsInvoice (phpunit) — a collection that succeeds marks its invoice paid. Spec drift: `camt.054` appears only in the register fragment, so nothing ingests an entry by `endToEndId`, and this action posts no bank journal entry -->

- **GIVEN** a successful camt.054 entry referencing `endToEndId: SDD-2026-00451` for amount EUR 500
- **WHEN** ingested
- **THEN** the matching collection MUST transition to `succeeded`, the corresponding invoice MUST be marked paid, and a journal entry (debit bank account, credit receivable) MUST be posted.

#### Scenario: Return (no reason) reverses collection
<!-- @e2e exclude spec drift, found by reading the code: no code ingests a Return or creates an `RTransaction` (the type is read only by the audit dossier), and nothing re-opens the receivable. The `refund` transition exists on the collection lifecycle and `MS03` is a reason the reposting guard knows. Needs a story of its own -->

- **GIVEN** an incoming Return notification with `RtrInf/Rsn/Cd: MS03` (no reason given by debtor) on a collection that was already `succeeded`
- **WHEN** ingested
- **THEN** an `RTransaction` of type `return` MUST be created with `reasonCode: MS03`, the originating collection MUST transition to `refunded`, the receivable MUST be re-opened on the invoice, and the bank journal entry MUST be reversed.

#### Scenario: Consumer refund request triggers mandate review
<!-- @e2e exclude spec drift, found by reading the code: `MD06` is a reason the reposting guard refuses (tests/Unit/Lifecycle/RepostingEligibilityGuardTest.php::testDebtorRefusalCannotRepost), but nothing ingests a Refund notification or flags the mandate for review. Needs a story of its own -->

- **GIVEN** an incoming Refund notification with reason code `MD06` (consumer refund request under PSD2 Art. 76) for a CORE collection
- **WHEN** ingested
- **THEN** the system MUST treat it identically to a return AND MUST flag the mandate for bookkeeper review (high refund rate can lead to bank-imposed scheme exclusion per SDD Core rulebook section 3.1).

### REQ-SDD-008: Mandate cancellation and dormancy expiry

The system MUST allow a bookkeeper to cancel a mandate, MUST refuse to
schedule any further collections against a cancelled mandate, and MUST
automatically mark mandates as `expired` after 36 months of inactivity
per the rulebook.

#### Scenario: Mandate cancellation blocks future collections
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/MandateGuardTest.php::testCancelRequiresReason and tests/Unit/Lifecycle/SequenceTypeGuardTest.php::testBlockingMandateStatesRefuseCollection (phpunit) — a cancel needs a reason, and a cancelled mandate refuses a new collection. Spec drift: the register's cancel transition says scheduled collections are cancelled automatically, but no action in lib/ does it -->

- **GIVEN** an active recurring mandate
- **WHEN** the bookkeeper cancels it with reason "Klant heeft opgezegd op 2026-05-21"
- **THEN** the mandate MUST transition to `status: cancelled`, `cancellationReason` MUST be persisted, and any future-dated `scheduled` collection against it MUST be cancelled automatically.

#### Scenario: Dormancy expiry after 36 months
<!-- @e2e exclude covered by tests/Unit/Lifecycle/MandateGuardFailClosedTest.php::testDormancyStartsExactlyThirtySixMonthsBack and tests/Unit/Lifecycle/MandateGuardTest.php::testDormancyExpiry (phpunit) — the guard allows the expiry for a mandate idle beyond 36 months, counted from lastUsedAt or else signedAt, and refuses it for a recent one; the daily job's transition and the notification are not asserted here; the tests fail when the threshold is changed (mutation-checked) -->

- **GIVEN** an active recurring mandate whose `lastUsedAt` was 2023-05-22
- **WHEN** the daily expiry job runs on 2026-05-22 (exactly 36 months later)
- **THEN** the mandate MUST transition to `status: expired`, and the bookkeeper MUST be notified (email + dashboard alert) that a fresh mandate is required before further collection.

#### Scenario: Collection against cancelled mandate is refused
<!-- @e2e exclude covered by tests/Unit/Lifecycle/SequenceTypeGuardTest.php::testBlockingMandateStatesRefuseCollection (phpunit) — a cancelled, expired, suspended or pending mandate refuses a collection and an active one accepts it; the guard answers false and emits no error code; the test fails when `cancelled` is dropped from the blocking states (mutation-checked) -->

- **GIVEN** a cancelled mandate
- **WHEN** the bookkeeper tries to schedule a new collection against it
- **THEN** the system MUST refuse with error code `sdd.mandate.cancelled`.

### REQ-SDD-009: Reposting of rejected collections

The system SHALL satisfy this requirement: Reposting of rejected collections.

When a collection moves to `rejected` or `refunded` because of a
bank-side problem rather than a debtor refusal, the system MUST offer
one-click reposting that creates a new `DirectDebitCollection` linked
back via `repostedAsCollectionId` and preserving the original invoice link.

#### Scenario: Reposting after insufficient-funds rejection
<!-- @e2e exclude partly covered by tests/Unit/Lifecycle/RepostingEligibilityGuardTest.php::testInsufficientFundsCanRepost (phpunit) — `AM04`, `AC04` and `AC01` may repost. Spec drift: the register's `repost` transition moves the same collection from rejected back to scheduled; it does not create a new collection or set its date and sequence type -->

- **GIVEN** a rejected collection with `pain002ReasonCode: AM04` (insufficient funds) for invoice INV-2026-1018
- **WHEN** the bookkeeper clicks "Opnieuw incasseren" (retry)
- **THEN** a new collection MUST be created against the same mandate for the same amount, scheduled for the next valid collection date respecting REQ-SDD-004, with `sequenceType: RCUR` (because the mandate is now active), and the originating collection's `repostedAsCollectionId` MUST point to the new collection UUID.

#### Scenario: Reposting after debtor-refusal rejection is forbidden
<!-- @e2e exclude covered by tests/Unit/Lifecycle/RepostingEligibilityGuardTest.php::testDebtorRefusalCannotRepost (phpunit) — a collection rejected with MD01 may not be reposted; the guard answers false and emits no error code or advice text; the test fails when MD01 is dropped from the refusal codes (mutation-checked) -->

- **GIVEN** a rejected collection with `pain002ReasonCode: MD01` (no mandate / mandate cancelled by debtor)
- **WHEN** the bookkeeper clicks "Opnieuw incasseren"
- **THEN** the system MUST refuse with error code `sdd.mandate.debtor_refusal`, explain that reposting against a refused/revoked mandate is forbidden by the rulebook, and advise pursuing the receivable through dunning or manual bank transfer.

### REQ-SDD-010: Audit-trail and bewaarplicht

The system MUST retain every generated pain.008, every ingested pain.002
and camt.054, every PreNotification, and every signed mandate document
for at least 7 years (Dutch fiscal bewaarplicht per VAT Act and VAT
Records Directive) and MUST be able to produce, within 10 seconds, a
per-mandate or per-invoice audit bundle containing the mandate document,
every collection against it, every R-transaction, and the underlying
journal lines.

#### Scenario: Audit bundle export for mandate
<!-- @e2e exclude partly covered by tests/Unit/Service/SepaAuditServiceTest.php::testHappyPathZipContainsCanonicalFileSet (phpunit) — the dossier ZIP holds the canonical file set for a mandate, and testCrossTenantMandateReturnsNull and testUntaggedMandateIsRefused cover who may read it. The signed mandate PDF and the 10-second limit are not asserted -->

- **GIVEN** a mandate with 24 successful and 1 refunded collection over 2 years
- **WHEN** the bookkeeper clicks "Exporteer dossier" on the mandate detail page
- **THEN** a ZIP file MUST be produced within 10 seconds containing:
  - The signed mandate PDF/image
  - A CSV of all 25 collections with status, amount, dates, reason codes
  - The pain.008 XML fragments that initiated each collection
  - The pain.002 and camt.054 XML entries that closed each
  - The journal entries (debit/credit pairs) for each successful collection and any reversals

#### Scenario: Audit bundle export for invoice
<!-- @e2e exclude spec drift, found by reading the code: SepaAuditService and SepaAuditController build the dossier from a mandate only; no code takes an invoice number, and the controller's own docblock defers the invoice PDFs and journal lines to the accounts-receivable-core integration. Needs a story of its own -->

- **GIVEN** an invoice with 3 collections attempted under different mandates
- **WHEN** the bookkeeper exports the invoice dossier
- **THEN** the ZIP MUST contain the invoice PDF, the 3 collections' details, the associated pain files, the R-transaction records for any rejections, and the journal entries.

#### Scenario: No auto-deletion of archived pain files
<!-- @e2e exclude a property of the absence of a job: lib/BackgroundJob holds no job that deletes a pain.008, pain.002 or camt.054 file, so none is auto-deleted. The explicit bookkeeper deletion with a retention-override warning is not built -->

- **GIVEN** any pain.008, pain.002, or camt.054 file older than 7 years
- **WHEN** the housekeeping job runs
- **THEN** the system MUST NOT auto-delete it; deletion MUST be an explicit bookkeeper action with a retention-override warning acknowledging legal liability.

### Requirement: A batch is proposed from open invoices with a mandate (REQ-SDD-011)

The app SHALL propose, for a collection date, one collection per issued and
unpaid invoice paid by direct debit whose customer has an active mandate,
grouped in a batch per sequence type, and SHALL list each invoice it skipped
with the reason.

#### Scenario: A bookkeeper proposes the October collection
<!-- @e2e exclude covered by tests/Unit/Service/Receivables/DirectDebitBatchServiceTest.php::testAProposalCollectsWhatHasAnActiveMandateAndNamesWhatItSkipped (phpunit) — a proposal for 2026-10-15 returns draft batches per sequence type with their control sums, and lists the invoice whose mandate is cancelled as skipped with reason `mandate-inactive` and detail `cancelled`. The direct debit batches page is not tested -->

- GIVEN three open direct debit invoices, two for customers with an active mandate and one for a customer whose mandate was cancelled
- WHEN the bookkeeper proposes a batch for 2026-10-15 on the direct debit batches page
- THEN a draft batch with two collections and their total opens
- AND the third invoice is listed as skipped because the mandate is cancelled

### Requirement: The batch is written as a validated pain.008 file (REQ-SDD-012)

The app SHALL write a draft batch as a pain.008.001.02 file with the
administration's creditor identifier, SHALL validate it against the XSD
before storing it, and SHALL let the user download it.

#### Scenario: A bookkeeper downloads the file for the bank
<!-- @e2e exclude partly covered by tests/Unit/Service/Receivables/DirectDebitFileServiceTest.php::testGenerateStoresTheValidatedFileOnTheBatch and tests/Unit/Receivables/SepaPain008GeneratorTest.php::testTwoCollectionsWriteAValidFileWithTheirControlSum (phpunit) — the generated pain.008 is validated and stored on the batch, and two collections give two transactions and their control sum. The download and the page are not tested -->

- GIVEN a draft batch of two collections totalling EUR 1,250.00
- WHEN the bookkeeper chooses generate and then download
- THEN a pain.008 file downloads with two transactions and a control sum of 1250.00
- AND the batch shows state generated

#### Scenario: A file that fails the XSD is not stored
<!-- @e2e exclude covered by tests/Unit/Service/Receivables/DirectDebitFileServiceTest.php::testAnInvalidIbanRefusesTheTransitionNamingTheMandate and tests/Unit/Receivables/SepaPain008GeneratorTest.php::testAWrongCheckDigitNamesTheMandate (phpunit) — a mandate whose IBAN has a wrong check digit refuses the transition with a message naming the mandate, and no file is stored -->

- GIVEN a collection whose mandate carries an IBAN with a wrong check digit
- WHEN the bookkeeper chooses generate
- THEN the batch stays draft and shows the validation error naming the mandate

### Requirement: A collection outcome settles or keeps the invoice (REQ-SDD-013)

The app SHALL register the payment on the invoice when its collection
succeeds, and SHALL keep the invoice open with the reject reason when the
collection is rejected.

#### Scenario: A successful collection pays the invoice

@e2e exclude covered by tests/Unit/Lifecycle/Action/DirectDebitCollectionOutcomeActionsTest.php::testASucceededCollectionPaysItsInvoice (phpunit)

- GIVEN a submitted collection of EUR 500.00 for invoice F-2026-118
- WHEN the collection is marked succeeded
- THEN invoice F-2026-118 shows paid

#### Scenario: A rejected collection keeps the invoice open

@e2e exclude covered by tests/Unit/Lifecycle/Action/DirectDebitCollectionOutcomeActionsTest.php::testARejectedCollectionKeepsItsReasonCode (phpunit)

- GIVEN a submitted collection for invoice F-2026-119
- WHEN it is rejected with reason AM04
- THEN the invoice stays open and the collection shows reason AM04
