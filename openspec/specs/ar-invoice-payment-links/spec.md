# ar-invoice-payment-links Specification

## Purpose
TBD - created by archiving change shillinq-payment-webhook-controller-test-coverage. Update Purpose after archive.

## Requirements

### Requirement: REQ-APL-009 — PaymentRequestWebhookController's signature-gated dispatch SHALL have controller-level test coverage

`PaymentRequestWebhookController::handle()` SHALL have unit test coverage exercising the
controller itself — the `#[PublicPage]` + `#[NoCSRFRequired]` HTTP entry point at
`/api/v1/payment-requests/webhook/{gateway}` (raw body read, signature verification, event
extraction, dispatch) — not only the downstream `PaymentReconciliationService` it calls.
Coverage SHALL prove both the accept path and every reject path fail closed without invoking
reconciliation: valid signature + known event → dispatched; invalid/missing signature → 400
with zero reconciliation-service invocations; unconfigured gateway secret → rejected
(fail-closed); unknown `{gateway}` → 404 before any signature/body processing; malformed JSON
body → 400.

#### Scenario: Valid signature and known event reaches reconciliation

- **WHEN** `handle()` receives a raw body with a valid HMAC signature for the configured
  gateway secret and a well-formed, parseable event
- **THEN** the reconciliation service is invoked exactly once with the extracted event and the
  response reflects its result (200 success or 202 idempotent no-op)

@e2e exclude covered by tests/Unit/Controller/PaymentWebhookIntakeCharacterisationTest.php::testPaymentRequestEventNormalisation (phpunit)

#### Scenario: Invalid signature rejects without touching reconciliation

- **WHEN** `handle()` receives a raw body whose signature does not match the configured secret
- **THEN** the response is 400 `invalid-signature` AND the reconciliation service receives no
  invocation

@e2e exclude covered by tests/Unit/Controller/PaymentWebhookIntakeCharacterisationTest.php::testRefusedCallsAreRefusedByBothWebhooks (phpunit)

#### Scenario: Unconfigured secret fails closed

- **WHEN** no shared secret is configured for the requested gateway
- **THEN** `handle()` rejects the request (fails closed) rather than treating the absence of a
  configured secret as "skip verification"

@e2e exclude covered by tests/Unit/Controller/PaymentWebhookIntakeCharacterisationTest.php::testRefusedCallsAreRefusedByBothWebhooks (phpunit)

#### Scenario: Unknown gateway short-circuits before signature processing

- **WHEN** `{gateway}` is outside `['mollie', 'stripe']`
- **THEN** `handle()` returns 404 `unknown-gateway` and never reads the configured secret or
  attempts signature verification

@e2e exclude covered by tests/Unit/Controller/PaymentWebhookIntakeCharacterisationTest.php::testAnUnknownGatewayNeverReadsTheSecretOrTheSignature (phpunit)

### Requirement: A user takes an invoice's payment on the spot on their phone (REQ-RPPO-005)

On `ARInvoiceDetail` of an open invoice, a user with a registered payment
device SHALL be able to take the open amount as a point-of-sale payment on that
device through integriq, and the capture SHALL settle the invoice as any
provider payment does. When the provider cannot push the payment to the device,
the page SHALL show the checkout as a QR code instead.

#### Scenario: A plumber is paid at the door

- GIVEN a plumber with a registered phone and open invoice 2026-0601 of EUR 145.20
- WHEN they choose Take payment now on the invoice page and the customer taps their card on the phone
- THEN the invoice page shows paid within the minute, with the provider payment id

### Requirement: A counter sale is a simplified invoice issued on capture (REQ-RPPO-006)

A user SHALL be able to record a counter sale on a phone-sized page with lines,
VAT per line and an optional customer, take its payment as in REQ-RPPO-005,
and on capture shillinq SHALL issue it as a paid simplified invoice. A failed or
abandoned payment SHALL leave a cancelled draft and nothing booked.

#### Scenario: A market stall sells a tea tin

- GIVEN a shop assistant on the Counter sale page with one line Theeblik groot EUR 12.50 at 21 percent VAT
- WHEN the customer pays on the assistant's phone
- THEN a paid simplified invoice of EUR 12.50 on the counter-sales debtor exists

#### Scenario: The customer walks away

- GIVEN the same counter sale
- WHEN the payment is abandoned
- THEN the draft is cancelled and no invoice is issued

@e2e exclude covered by tests/Unit/Service/Payout/CounterSaleServiceTest.php::testAnAbandonedSaleIsCancelled (phpunit)

### Requirement: An administrator can hand out the sandbox checkout (REQ-RPL-007)

Shillinq SHALL offer an administrator setting "Sandbox payments", off by default. While it is off, a payment integriq creates on its log provider SHALL stay dormant as REQ-RPL-002 requires. While it is on, such a payment SHALL be treated as live: the request SHALL store the checkout integriq returned and its provider payment id, so the payer can open integriq's sandbox checkout and the payment is recorded through integriq's status event like any other (REQ-RPL-003). The setting SHALL NOT change how payments on a live provider are handled.

#### Scenario: Off by default, no link
@e2e exclude covered by tests/Unit/Service/External/Integriq/IntegriqPaymentAdapterTest.php::testALogProviderSourceIsDormantWithoutALink and the first half of ::testSandboxPaymentsHandsOutTheLogProviderCheckout (phpunit): a log-provider answer is dormant with no checkout while the switch is off or unset; the request raising that follows (PaymentLinkCreatorTest::testADormantProviderGivesNothing) adds no link fields.

- GIVEN a fresh install whose integriq source uses its log provider
- WHEN a payment request is raised
- THEN the request carries no link

#### Scenario: On, the sandbox checkout is handed out
@e2e exclude partly covered by tests/Unit/Service/External/Integriq/IntegriqPaymentAdapterTest.php::testSandboxPaymentsHandsOutTheLogProviderCheckout (phpunit): with the switch on, the log-provider answer is live and carries integriq's sandbox checkout and payment id. That the payer opening it records the request as paid is integriq's status event and is not asserted here.

- GIVEN an administrator turned Sandbox payments on
- AND integriq's source uses its log provider
- WHEN a payment request of EUR 25.00 is raised
- THEN the request carries integriq's sandbox checkout as its payment link
- AND when the payer opens it, the request is recorded as paid

#### Scenario: A capture that cannot be booked is surfaced, not dropped

@e2e exclude covered by tests/Unit/Service/PaymentReconciliationServiceTest.php::testUnmappedRequestTypeDoesNotBook and ::testMissingClearingAccountDoesNotBook (phpunit): a captured object request with no bookable revenue or clearing account books nothing and is saved as captured_unapplied with a failureReason naming why

- GIVEN a payment request raised on an object whose request type has no bookable revenue account
- WHEN integriq reports the payment as captured
- THEN the request is in `captured_unapplied` with the reason it could not be booked

### Requirement: The payer returns to the app that raised the request (REQ-RPL-008)

A payment request raised through the payment-request leaf MAY carry a `returnUrl`. Shillinq SHALL use it as the provider session's return address when it is an absolute http(s) URL on the instance's own scheme, host and port. Any other value SHALL be ignored, and the configured payer return URL, or else the instance root, SHALL be used. The return address SHALL NOT be stored on the request.

#### Scenario: The portal fee returns to the portal page

- GIVEN dossiq raises a leges request of EUR 25.00 for a resident with the return address of the portal's request page on this instance
- WHEN the resident completes the payment
- THEN the provider sends the resident back to that page

@e2e exclude covered by tests/Unit/Service/Payment/PaymentLinkCreatorTest.php::testAReturnAddressOnThisInstanceIsUsed (phpunit)

#### Scenario: A foreign return address is ignored

- GIVEN a request raised with a return address on another host
- WHEN its payment link is created
- THEN the session returns to the configured payer return URL, or to the instance root

@e2e exclude covered by tests/Unit/Service/Payment/PaymentLinkCreatorTest.php::testAReturnAddressOnAnotherOriginIsIgnored (phpunit)

### Requirement: REQ-APL-001 — The system SHALL track invoice payment attempts as an OpenRegister-managed PaymentRequest schema that stores no PCI data

Every payment attempt MUST be a `PaymentRequest` object (register
fragment `ar-invoice-payment-links.json`) holding the invoice reference,
amount, currency, gateway, the opaque `paymentIntentId` /
`providerPaymentId`, state, expiry, failure reason, settlement and fee
data. It MUST NOT hold card data or gateway tokens.

#### Scenario: A payment attempt is recorded
@e2e exclude covered by tests/Unit/Service/ArPaymentLinksFragmentTest.php::testAPaymentAttemptIsRecordedAsAPendingRequestWithoutCardData (phpunit): the request starts in pending and its schema stores the invoice reference, amount, currency and gateway and no card field. The stored object itself is written by OpenRegister

- GIVEN invoice `INV-2026-0042` of 121.00 EUR
- WHEN a payment request is raised for it
- THEN a `PaymentRequest` in state `pending` stores the invoice reference, amount and gateway and no card data

### Requirement: REQ-APL-002 — The payment link SHALL be a declarative calculation resolving to the OpenConnector hosted payment UI, valid only while the request is pending and the invoice unpaid

`PaymentRequest.paymentLink` MUST be declared in
`x-openregister-calculations`, resolved through OpenConnector's hosted
payment UI with a signed token (no Mollie or Stripe URL built in app
code), and MUST be visible only while `state` is `pending`.

#### Scenario: A captured request has no link
@e2e exclude partly covered by tests/Unit/Service/Payment/PaymentLinkCreatorTest.php::testARequestThatCannotBeChargedIsNotSentToTheProvider (phpunit): a request in state captured is never sent to the provider and gets no link fields. That a read of the stored request hides the declarative paymentLink calculation is OpenRegister's behaviour and is not asserted here.

- GIVEN a payment request that was captured
- WHEN the request is read
- THEN it shows no payment link

### Requirement: REQ-APL-005 — A captured payment SHALL settle the invoice through the existing AR lifecycle, with failures surfaced as captured_unapplied and never silently dropped

The `PaymentRequest` lifecycle MUST have the states `pending`,
`authorized`, `captured`, `captured_unapplied`, `failed`, `expired`,
`voided`, `refund_requested`, `refunded` and `credited`. A capture that
cannot settle its invoice MUST go to `captured_unapplied` (transition
`markUnapplied`) for an operator to resolve, and `captured_unapplied`
counts as paid towards the provider. Captures MUST record the gateway
payout reference in `settlementReference`, which feeds the bank
reconciliation's payout matching.

#### Scenario: The invoice was already settled
@e2e exclude covered by tests/Unit/Service/PaymentReconciliationServiceTest.php::testCaptureOnSettledInvoiceBecomesUnapplied (phpunit): a capture on a paid invoice moves the request to captured_unapplied and writes no confirmation. That the request stays in the Payment requests list is the index page, not asserted here

@e2e exclude covered by tests/Unit/Service/PaymentReconciliationServiceTest.php::testCaptureOnSettledInvoiceBecomesUnapplied (phpunit): a capture against an invoice that cannot take it is saved as captured_unapplied with no confirmation, and tests/Unit/Service/ArPaymentLinksFragmentTest.php declares that state in the lifecycle

- GIVEN an invoice that cannot take the captured amount
- WHEN the gateway reports the capture
- THEN the request goes to `captured_unapplied` and stays listed for an operator

### Requirement: REQ-APL-007 — Payment outcomes SHALL be notified via the x-openregister-notifications dialect — never imperative dispatch

`PaymentRequest` MUST declare `paymentReceived` (state becomes
`captured`) and `paymentFailed` (state becomes `failed`) in
`x-openregister-notifications`, sent as Nextcloud notifications to the
users who may manage the request and to the `shillinq-finance` group.

#### Scenario: Finance hears about a payment
@e2e exclude covered by tests/Unit/Service/ArPaymentLinksFragmentTest.php::testTheFinanceGroupHearsThatAPaymentWasReceivedForTheInvoice (phpunit): the paymentReceived rule fires on captured, reaches the shillinq-finance group and reads "Payment received for invoice {{invoiceReference}}". Delivery is the OpenRegister notification engine

- GIVEN a pending request for `INV-2026-0042`
- WHEN it is captured
- THEN the finance group gets "Payment received for invoice INV-2026-0042"

### Requirement: REQ-APL-008 — The UI SHALL ship as ADR-037 manifest pages with ENGLISH i18n source keys

The fragment `src/manifest.d/ar-invoice-payment-links.json` MUST declare
the menu entries "Payment requests" and "Refunds to pay", the index
`PaymentRequests` (`/bookkeeping/payment-requests`) and the detail
`PaymentRequestDetail` (`/bookkeeping/payment-requests/:id`), with
English source strings.

#### Scenario: Following up a failed payment

- GIVEN a failed payment request
- WHEN the bookkeeper opens Payment requests
- THEN the request is listed and its detail shows the failure reason

### Requirement: A payment request gets a live link from the provider through integriq (REQ-RPL-001)

When a `PaymentRequest` is raised by the leges intake, the case panel, the
contribution raise or the portal pay flow, shillinq SHALL ask integriq's live
payment providers for a payment through a typed command event and SHALL store
the checkout link, the provider payment id and the checkout expiry on the
request. The request MUST NOT carry a link that no provider created.

#### Scenario: A case handler sends a leges payment link

- GIVEN a case handler on case Z-2026-00188 in dossiq with the payment requests panel, and a live Mollie source in integriq
- WHEN they create a leges request of EUR 97.50 and choose Send payment link
- THEN the applicant receives a mail with a Mollie checkout link
- AND the panel shows the request as pending with the link

### Requirement: Without a live provider there is no fake link (REQ-RPL-002)

When integriq is absent, the command event is not handled, or integriq's source
uses its log provider, the request SHALL carry no link and SHALL show that
online payment is not set up and where to set it up, and the Send payment link
action SHALL be disabled with that reason.

#### Scenario: An instance without a payment source

- GIVEN an instance whose integriq has no active payment source
- WHEN a bookkeeper opens a new payment request on the Payment requests page
- THEN the page says online payment is not set up and names integriq's payment source
- AND Send payment link is disabled

### Requirement: A payment reported by integriq is recorded automatically (REQ-RPL-003)

Shillinq SHALL take every `nl.conduction.payment.status` CloudEvent integriq
saves in its event register and reconcile it against the request with that
provider payment id: `captured` SHALL move the request to captured and settle
its invoice to paid, `failed` and `voided` SHALL be recorded with the reason.
A repeated event MUST change nothing.

#### Scenario: The applicant pays and the case sees it

- GIVEN the pending leges request of EUR 97.50 with provider payment id tr_example0002
- WHEN the applicant pays by iDEAL and integriq reports captured
- THEN the payment requests panel on case Z-2026-00188 shows paid with the date, without anyone pressing settle

#### Scenario: A paid invoice closes itself

- GIVEN invoice 2026-0412 with a pending request
- WHEN integriq reports the request captured
- THEN the invoice shows state paid on its AR invoice page

### Requirement: The invoice carries a pay link that works until it is paid (REQ-RPL-004)

The PDF and the mail of an open `ARInvoice` SHALL carry a pay URL signed for that
invoice, which, when followed, opens a live checkout for the amount still open,
reusing an unexpired checkout or creating a new one. For a paid or written-off
invoice the URL SHALL say so and open no checkout. A URL whose signature does
not verify MUST open nothing.

#### Scenario: A customer pays from the PDF three weeks later

- GIVEN invoice 2026-0412 mailed on 2026-10-01 with its pay link, whose first checkout expired the same day
- WHEN the customer follows the link on 2026-10-22
- THEN a new iDEAL checkout for EUR 302.50 opens

#### Scenario: The link after payment

- GIVEN invoice 2026-0412 paid
- WHEN the customer follows the link again
- THEN the page says the invoice has been paid and opens no checkout
