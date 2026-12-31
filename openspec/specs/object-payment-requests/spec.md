# object-payment-requests Specification

## Purpose
A payment request in shillinq asks a debtor for money on behalf of another app, for leges, a deposit or a school contribution, with or without an invoice behind it. This spec covers who raised a request and how: the requester is stored on every request, and an app holding the `paymentActionApps` grant can raise one as the system, with `requestedBy` set to `app:<appId>`, while every other caller is refused and nothing is written. The object-backed request itself (REQ-SOPR-001 to REQ-SOPR-005) came from the change `case-payment-requests`, archived 25 Nov 2026.

## Requirements

### Requirement: A payment request may stand on an object (REQ-SOPR-001)

Shillinq SHALL extend `PaymentRequest` with `subjectKind` (enum `invoice`,
`object`, default `invoice`), `subject` (a semantic reference, ADR-048),
`requestType` (enum `leges`, `dwangsom`, `deposit`, `other`),
`description`, `debtor`, `dueAt` and `revenueAccount`, and SHALL make
`invoiceReference` optional. `subject` and `requestType` SHALL be required
when `subjectKind = object`; `invoiceReference` SHALL be required when
`subjectKind = invoice`. At most one `pending` request SHALL exist per
`(subject, requestType)`.

#### Scenario: A request on a case validates without an invoice

- GIVEN a `PaymentRequest` with `subjectKind = object`, a `subject` naming a case, `requestType = dwangsom` and an `amount`
- WHEN it is saved
- THEN OpenRegister accepts it and the existing invoice calculation does not run

@e2e exclude covered by tests/Unit/Service/ObjectPaymentRequestValidatorTest.php::testObjectRequestValidatesWithoutAnInvoice (phpunit)

#### Scenario: A second pending request of the same type is refused
@e2e exclude covered by tests/Unit/Service/ObjectPaymentRequestValidatorTest.php::testSecondPendingRequestOfTheSameTypeIsRefused (phpunit)

- GIVEN a `pending` `leges` request on a case
- WHEN a second `leges` request is created on that case
- THEN validation refuses it and names the existing request

### Requirement: Settlement of an object request books a receipt (REQ-SOPR-002)

When an object request reaches `captured`,
`PaymentReconciliationService` SHALL post one `GLTransaction` with a
receipt line against the `Account` mapped to the `requestType` in
`paymentRevenueAccounts` and a clearing line, carrying the subject in the
memo. An unmapped `requestType` SHALL leave the request in
`captured_unapplied` with a reason naming the missing mapping. A domain
app SHALL NOT book the receipt itself (ADR-107).

#### Scenario: A captured dwangsom lands on the mapped revenue account
@e2e exclude covered by tests/Unit/Service/PaymentReconciliationServiceTest.php::testCapturedObjectRequestBooksOnTheMappedRevenueAccount (phpunit)

- GIVEN `paymentRevenueAccounts` maps `dwangsom` to account 8400 and a `pending` dwangsom request
- WHEN the signed webhook reports the payment captured
- THEN the request is `captured` and one `GLTransaction` exists with a line on 8400 for the amount and the case in its memo

#### Scenario: An unmapped type does not book
@e2e exclude covered by tests/Unit/Service/PaymentReconciliationServiceTest.php::testUnmappedRequestTypeDoesNotBook (phpunit)

- GIVEN no mapping for `deposit`
- WHEN a deposit request is captured
- THEN the request is `captured_unapplied`, the reason names `deposit`, and no `GLTransaction` exists

### Requirement: Requests are a data-provider leaf with append (REQ-SOPR-003)

Shillinq SHALL register a leaf `shillinq-payment-requests` of kind
`data-provider`, storage strategy `app-local`, through
`RegisterLeafProvidersEvent`. `list` SHALL return the host object's
requests with state, amount, type, link and confirmation. `create` SHALL
append one request for the host object as the calling user, SHALL refuse a
caller without the `payment.request` action or without read on the host
object, and SHALL NOT call any action in the consuming app (ADR-066
decision 2).

#### Scenario: dossiq raises a dwangsom request on a case

- GIVEN dossiq places the leaf and a handler with the `payment.request` action
- WHEN dossiq's financial integration calls `create` with `requestType = dwangsom` and an amount
- THEN one `pending` request exists with the case as subject and `list` returns it with a `paymentLink`
- e2e: `tests/e2e/payment-request-leaf.spec.ts`

#### Scenario: A caller without the action is refused

- GIVEN a user whose groups are not mapped to `payment.request`
- WHEN that user calls `create`
- THEN the provider answers 403 and no request exists

@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testCallerWithoutTheActionIsRefusedAndNothingIsWritten (phpunit)

### Requirement: A panel shows and acts on the requests (REQ-SOPR-004)

Shillinq SHALL register a leaf `shillinq-payment-requests-panel` of kind
`render-surface` with `widget` and `tab` under one id. It SHALL list the
host object's requests and offer "Send payment link" (mails the link to
`debtor.email`) and "Mark paid by other means" (settles with a typed
`settlementReference` and books through REQ-SOPR-002). Both actions SHALL
run in shillinq's own bundle and DI context.

#### Scenario: A handler sends the link from the case
@e2e exclude covered by tests/Unit/Controller/PaymentRequestActionControllerTest.php::testPermittedHandlerSendsTheLinkAndRecordsIt (phpunit)

- GIVEN a `pending` request on a case with a debtor email
- WHEN the handler activates "Send payment link"
- THEN one mail with the `paymentLink` is dispatched to that address and the request records `linkSentAt`
- e2e: `tests/e2e/payment-request-panel.spec.ts`

#### Scenario: Descriptor and JS registration agree

- GIVEN both leaves are registered
- WHEN gate-24 inspects the app
- THEN each id has a descriptor and a JS registration with the complete render pair
- @e2e exclude parity is checked mechanically by gate-24

### Requirement: The debtor pays an object request through the portal (REQ-SOPR-005)

An object request whose `debtor` resolves to the subject's
`customerMasterId` claim SHALL appear in the customer manifest's
`paymentRequests` collection, and the `pay` action of
`portal-payment-initiation` SHALL charge the request's own `amount`,
server-side, when `subjectKind = object`. A request whose debtor resolves
to another master SHALL be unreachable, as REQ-SPC-021 requires.

#### Scenario: A citizen pays leges from the portal

- GIVEN a `pending` leges request whose debtor is the logged-in portal subject's master
- WHEN the subject activates pay
- THEN a checkout URL is returned for exactly the request's amount and the request moves to `authorized` on the provider's callback
@e2e exclude partly covered by tests/Unit/Service/Payment/PortalPaymentSessionServiceTest.php::testACitizenPaysARequestWithoutAnInvoice and ::testAnApplicantPaysOnlyTheLegesTheirOwnApplicationRaised (phpunit): a citizen's own pending request, with no invoice, gets a checkout URL for exactly the request's amount and its payment intent id is saved on the request; that the request moves to `authorized` on the provider's callback is not asserted here

### Requirement: REQ-SOPR-009: The requester of a leaf payment request SHALL be kept

PaymentRequest SHALL declare `requestedBy` (the Nextcloud user id of the caller),
so the value the leaf API writes (REQ-SOPR-003) is stored. Every key the leaf
writes SHALL be a declared PaymentRequest property.

#### Scenario: The leaf payload writes only declared fields
@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testEveryWrittenKeyIsADeclaredPaymentRequestProperty (phpunit)

- GIVEN a mapped caller raising a request on a host object
- WHEN the leaf builds the request
- THEN `requestedBy` is the caller and every key is declared on PaymentRequest

### Requirement: A granted app raises a request without a user (REQ-SOPR-010)

Shillinq SHALL let an administrator grant `payment.request` to an app in the
app config key `paymentActionApps` (a JSON object from action to app ids).
The leaf SHALL offer `createAsApp(appId, register, schema, objectId,
payload)` beside `create`. It SHALL raise the same request as `create` when
the app is named for `payment.request` and is enabled, with or without a
signed-in user, and SHALL record `requestedBy` as `app:<appId>`. It SHALL
refuse with a 403 and write nothing for an app that is not named, an app
named only for another action, an app that is not enabled, and an id that is
not an app id. No app SHALL carry an action by default. `create` SHALL stay
as REQ-SOPR-003 has it: no payload key SHALL make it act for an app.

#### Scenario: larpinq raises the fee for a promoted registration

- GIVEN `paymentActionApps` is `{"payment.request": ["larpinq"]}` and larpinq is enabled
- AND nobody is signed in (larpinq's daily job moves a waitlisted registration up)
- WHEN larpinq calls `createAsApp('larpinq', ...)` on the registration with an amount
- THEN one `pending` request exists with the registration as subject and `requestedBy` `app:larpinq`
- @e2e exclude a background caller has no browser; covered by PHPUnit on `PaymentRequestLeafProvider::createAsApp()`

#### Scenario: An app without the grant is refused
@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testAnAppThatIsNotGrantedIsRefusedAndNothingIsWritten (phpunit)

- GIVEN `paymentActionApps` names only dossiq for `payment.request`
- WHEN larpinq calls `createAsApp('larpinq', ...)`
- THEN the leaf answers 403 and no request exists

#### Scenario: A request cannot claim an app

- GIVEN larpinq carries the grant
- WHEN an anonymous caller posts to the leaf's create route with `callerApp: larpinq` in the body
- THEN the leaf answers 403 and no request exists

@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testAPayloadCannotClaimAnApp (phpunit)

### Requirement: A fee rule has a name and a calculation

A fee schedule MAY carry a `name`, a `variantValue` and a `calculation`: `fixed`, `percentage` (with `percentage`,
`minimumAmount` and `baseProperty`), `per_unit` (with `unitPrice` and `baseProperty`) or `refund_percentage` (with
`percentage`). A schedule whose calculation lacks a field it needs SHALL be refused at save. Resolving for an object
SHALL prefer a schedule for the object's own variant over one without a variant, and SHALL work the amount out from the
object; when the object lacks the base value the amount SHALL be left off rather than be zero.

#### Scenario: Building costs
@e2e exclude covered by tests/Unit/Service/FeeCalculationTest.php::testBuildingCostsArePercentagedWithAMinimum (phpunit)

- **GIVEN** a percentage fee of 2.35 with a minimum of 125 on `bouwkosten`
- **WHEN** a case with `bouwkosten` 100000 is resolved
- **THEN** the amount is 2350.00; with `bouwkosten` 1000 it is 125.00

#### Scenario: Trees on the felling route

- **GIVEN** a type fee of 245 and a per-unit fee of 82.40 for variant "Kappen"
- **WHEN** a case on variant "Kappen" with 2 trees is resolved
- **THEN** the per-unit fee applies with 164.80; a case on another variant gets 245

@e2e exclude covered by tests/Unit/Service/FeeScheduleServiceTest.php::testTheVariantsFeeWinsOverTheTypes (phpunit)

### Requirement: An event fee is a request type (REQ-ORS-001)

`PaymentRequest.requestType` SHALL accept `event-fee`, and a capture of an `event-fee` request SHALL book against the revenue account the `paymentRevenueAccounts` mapping gives for `event-fee`.

#### Scenario: Larpinq asks for an event fee

- GIVEN an administrator who mapped `event-fee` to revenue account 8100
- WHEN larpinq creates a request through the `shillinq-payment-requests` leaf with `requestType: event-fee` and amount 85.00 for Anna's registration
- THEN the request is saved as `pending`
- AND its capture books 85.00 against account 8100
@e2e exclude partly covered by tests/Unit/Service/ObjectPaymentRequestValidatorTest.php::testAnEventFeeIsAnObjectRequestType (phpunit: `event-fee` is a known object request type and an event-fee request passes the PaymentRequest schema). That the request is saved as pending through the leaf and that its capture books against account 8100 are not asserted.

### Requirement: A request carries a unique transfer reference (REQ-ORS-002)

The leaf's `create` SHALL accept `paymentReference` and store it on the request. Validation SHALL refuse a reference of fewer than 6 characters and a reference that a `pending` or `authorized` request already carries.

#### Scenario: A reference in use is refused

- GIVEN a pending request with reference `WC26-0042`
- WHEN larpinq creates another request with reference `WC26-0042`
- THEN the leaf refuses it and names the existing request
@e2e exclude partly covered by tests/Unit/Service/ObjectPaymentRequestValidatorTest.php::testDuplicateOpenReferenceIsRefused (phpunit: a second request with a reference that an open request already holds is refused with the message naming the reference, and a captured request does not block it). That the refusal names the existing request is not asserted.

### Requirement: A bank line that quotes a reference is matched to the request (REQ-ORS-003)

When a `BankStatementLine` is saved whose `reference` or `remittanceInfo` contains a pending object request's `paymentReference` as a whole token, shillinq SHALL create a `ReconciliationMatch` with `targetType` `payment-request`. The match SHALL be confirmed at once only when exactly one request matches and the line's amount equals the amount still open; otherwise it SHALL stay a `candidate`.

#### Scenario: A transfer with the reference and the full amount is matched

- GIVEN a pending request `WC26-0042` for 85.00
- WHEN a bookkeeper imports a CAMT.053 statement with a line of 85.00 whose remittance reads "Winter Court WC26-0042 Anna"
- THEN a confirmed `payment-request` match links the line to the request

@e2e exclude covered by tests/Unit/Service/Bank/ObjectRequestBankMatchTest.php::testConfirmedMatchSettlesAndBooksOnce (phpunit)

#### Scenario: A transfer for less waits for the bookkeeper

- GIVEN the same request
- WHEN the line is 50.00
- THEN the match is a `candidate` on the unmatched items page and the request stays `pending`

@e2e exclude covered by tests/Unit/Service/Bank/ObjectRequestBankMatchTest.php::testAPartialAmountWaitsForTheBookkeeper (phpunit); the test asserts the match is pending and the request unsettled, and the unmatched-items page itself is not asserted

### Requirement: A confirmed bank match settles the request once (REQ-ORS-004)

On a confirmed `payment-request` match, shillinq SHALL append a `bank-transfer` settlement with the line's amount and reference, set `settledAt`, and book the receipt with the bank account on the debit side. When the request has an `invoiceReference`, it SHALL settle that invoice instead and book nothing on the object.

#### Scenario: Larpinq sees the registration paid

- GIVEN the confirmed match from REQ-ORS-003
- WHEN larpinq's listener reads the request's object event
- THEN the request shows `settledVia` `bank-transfer` and a `settledAt`
- AND the ledger holds one receipt of 85.00 for it

@e2e exclude covered by tests/Unit/Service/Bank/ObjectRequestBankMatchTest.php::testConfirmedMatchSettlesAndBooksOnce (phpunit), which asserts `settledVia` `bank-transfer`, `settledAt` and the one receipt of 85.00 (account 8100 credit, bank debit)

### Requirement: The debtor gets one receipt mail (REQ-ORS-005)

When `settledAt` is first set on a request with `subjectKind` `object` and a known `debtor.email`, shillinq SHALL mail the debtor the description, the amount, the date, the reference and the confirmation summary, and SHALL record `receiptSentAt`. A request with `receiptSentAt` set SHALL NOT be mailed again.

#### Scenario: Anna gets a receipt after paying online

- GIVEN Anna's pending request with her email address
- WHEN the payment provider reports it captured
- THEN Anna receives one mail naming "Winter Court 2026", 85.00 and `WC26-0042`
- AND a replay of the same provider event sends no second mail

@e2e exclude covered by tests/Unit/Listener/ObjectRequestSettledListenerTest.php::testProviderCaptureMailsTheDebtorOnce (phpunit)

### Requirement: An invoice asked for at create stands behind the request (REQ-ORS-006)

When the leaf's `create` receives `invoiceRequested: true`, shillinq SHALL issue one `ARInvoice` to the debtor's `CustomerMaster` for the request's description and amount and SHALL set the request's `invoiceReference`, so a capture settles the invoice and books the income once. Such a call SHALL name the `administrationId` that bills the invoice; without it, or without a debtor, the leaf SHALL refuse the call and write nothing.

#### Scenario: A player who asked for an invoice gets one

- GIVEN Sanne's registration with "Request an invoice" chosen
- WHEN larpinq creates her request with `invoiceRequested: true`
- THEN an issued invoice for 85.00 exists for Sanne
- AND the request's `invoiceReference` names it
@e2e exclude covered by tests/Unit/Service/ObjectRequestInvoiceServiceTest.php::testInvoiceStandsBehindTheRequest (phpunit: creating a request for registration reg-42 with an invoice flag issues one ARInvoice of 85.00 for a customer made from the player's e-mail address, and the request's `invoiceReference` is that invoice's id).

### Requirement: An app reads the requests on its own object as the system (REQ-SOPR-012)

The payment leaf SHALL offer `listAsApp(appId, register, schema, objectId)` for an enabled app granted `payment.request` in `paymentActionApps`. It is the same grant `createAsApp` writes under (REQ-SOPR-010). It SHALL answer the same envelope as `list()`, with only that object's requests, read without the caller's rights and without the organisation filter, because there may be no user. Examples: the case app answering a resident's portal right after payment, or its job projecting the state under a service account. Any other app SHALL be refused with a 403 and nothing SHALL be read. Like `createAsApp`, the method SHALL NOT be reachable over OpenRegister's HTTP route: the app id comes from PHP in the calling app.

#### Scenario: The case app reads a captured fee with nobody signed in

- **GIVEN** dossiq is granted `payment.request` and a captured leges request stands on case `zaak-7`, written as the system
- **WHEN** dossiq calls `listAsApp('dossiq', 'dossiq', 'Zaak', 'zaak-7')` with no user
- **THEN** the answer lists that request with its state, and no request of another case

@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testAGrantedAppListsTheRequestsOnItsObjectAsTheSystem (phpunit)

#### Scenario: An app without the grant reads nothing
@e2e exclude covered by tests/Unit/Integration/PaymentRequestLeafProviderTest.php::testAnAppThatIsNotGrantedIsRefusedAReadAndNothingIsRead (phpunit)

- **GIVEN** larpinq is not granted `payment.request`
- **WHEN** larpinq calls `listAsApp`
- **THEN** it is refused with a 403 and nothing is read

### Requirement: A fee schedule per type value (REQ-SOPR-006)

Shillinq SHALL declare a `feeSchedule` schema with `targetApp`,
`register`, `schema`, `typeProperty`, `typeValue`, `productRef`, `amount`,
`currency`, `revenueAccount`, `payAtIntake` (enum `required`, `optional`,
`later`), `validFrom` and `validTo`. When `productRef` is set the amount
SHALL be read from the pipelinq product (ADR-107). At most one schedule
SHALL be valid per tuple on a given day.

#### Scenario: Two overlapping schedules for one type are refused
@e2e exclude covered by tests/Unit/Service/FeeScheduleResolutionTest.php::testOverlapMessages (phpunit)

- GIVEN a schedule for `dossiq/case` `caseType = bouwvergunning` valid all of 2026
- WHEN a second one for the same tuple valid from 2026-06-01 is saved
- THEN validation refuses it and names the overlapping schedule

### Requirement: The fee schedule page shows the revenue account's task field (REQ-SOPR-011)

Decided by Ruben on 9 Oct (Q-shillinq-2). `Account` SHALL carry an
optional `taskField`: the BBV task field (taakveld, for example `8.3`)
the account books to. When a fee schedule is saved, shillinq SHALL copy
the task field of its `revenueAccount` into the schedule's read-only
`revenueTaskField`, and the fee schedule page SHALL show it as a column.
An account without a task field, or a schedule without a revenue account,
leaves the column empty; nothing is guessed. The IV3 generator SHALL read
the same `Account.taskField` when a ledger line carries none.

#### Scenario: A schedule shows where its leges land

- GIVEN account 8300 with task field 8.3
- WHEN a fee schedule with revenue account 8300 is saved
- THEN the schedule's task field reads 8.3 on the fee schedule page
@e2e exclude partly covered by tests/Unit/Listener/FeeScheduleValidationListenerTest.php::testASavedScheduleCarriesItsRevenueAccountsTaskField (phpunit): saving a schedule copies the revenue account's task field into `revenueTaskField` (8.3 for account 8300) and clears it when the account has none; the fee schedule page lists `revenueTaskField` as a column (src/manifest.d/fee-schedules.json), which is not rendered here

#### Scenario: An account without a task field leaves the column empty

- GIVEN account 8300 without a task field
- WHEN a fee schedule with revenue account 8300 is saved
- THEN the schedule's task field is empty
@e2e exclude a save listener with no screen of its own; proven by tests/Unit/Listener/FeeScheduleValidationListenerTest.php (testAnAccountWithoutATaskFieldLeavesTheColumnEmpty: revenue account 8300 has no task field, so the schedule's revenueTaskField is null) (phpunit)

### Requirement: The journey raises the request and renders the checkout (REQ-SOPR-007)

A journey step of kind `payment` with provider `shillinq` SHALL, after the
object is written, resolve the schedule for the object's type value and
date, append one `leges` request on the object through
`shillinq-payment-requests`, and render the checkout of
`portal-payment-initiation`. `required` SHALL block completion until the
request is `authorized`; `optional` and `later` SHALL complete with the
request `pending` and the link in the receipt. No schedule SHALL complete
the step with `noFee` and no request. A resumed run SHALL reuse its
request.

#### Scenario: A citizen pays leges at the end of the application

- GIVEN a schedule of 245.00 EUR with `payAtIntake = required` for `bouwvergunning` and a journey with a `payment` step after the write
- WHEN the citizen reaches the step
- THEN one `pending` leges request of 245.00 exists on the new case, the checkout renders, and the journey completes only after the provider reports `authorized`
@e2e exclude partly covered by tests/Unit/Service/LegesIntakeStepServiceTest.php::testARequiredFeeRaisesARequestAndBlocksTheStep and ::testAnAuthorizedPaymentCompletesARequiredStep (phpunit): a required fee raises one pending request of 245.00 and blocks the step, and the step completes only once the request is authorized; the checkout rendering and the journey's own completion are not run here

#### Scenario: A type without a fee skips the step

- GIVEN no schedule for `melding`
- WHEN a `melding` journey reaches the payment step
- THEN the step completes with `noFee` and no request exists

@e2e exclude covered by tests/Unit/Service/LegesIntakeStepServiceTest.php::testATypeWithoutAFeeCompletesWithNoFee (phpunit)

### Requirement: The desk sees the fee and raises it in one click (REQ-SOPR-008)

`shillinq-payment-requests`'s `list` on a type object SHALL include the
valid schedule as `fee`. The panel on a created object of that type SHALL
offer "Raise leges request" with the amount, which appends the request
through `create` as the calling user.

#### Scenario: A clerk raises leges after a desk intake

- GIVEN a case of type `bouwvergunning` created at the desk and a valid schedule
- WHEN the clerk activates "Raise leges request" in the panel
- THEN one `pending` leges request of the schedule's amount exists on the case and the panel shows its link
- e2e: `tests/e2e/payment-request-panel.spec.ts`
