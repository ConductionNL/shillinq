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

- GIVEN a fresh install whose integriq source uses its log provider
- WHEN a payment request is raised
- THEN the request carries no link

#### Scenario: On, the sandbox checkout is handed out

- GIVEN an administrator turned Sandbox payments on
- AND integriq's source uses its log provider
- WHEN a payment request of EUR 25.00 is raised
- THEN the request carries integriq's sandbox checkout as its payment link
- AND when the payer opens it, the request is recorded as paid

#### Scenario: A capture that cannot be booked is surfaced, not dropped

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

- GIVEN invoice `INV-2026-0042` of 121.00 EUR
- WHEN a payment request is raised for it
- THEN a `PaymentRequest` in state `pending` stores the invoice reference, amount and gateway and no card data

### Requirement: REQ-APL-002 — The payment link SHALL be a declarative calculation resolving to the OpenConnector hosted payment UI, valid only while the request is pending and the invoice unpaid

`PaymentRequest.paymentLink` MUST be declared in
`x-openregister-calculations`, resolved through OpenConnector's hosted
payment UI with a signed token (no Mollie or Stripe URL built in app
code), and MUST be visible only while `state` is `pending`.

#### Scenario: A captured request has no link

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

- GIVEN an invoice that cannot take the captured amount
- WHEN the gateway reports the capture
- THEN the request goes to `captured_unapplied` and stays listed for an operator

### Requirement: REQ-APL-007 — Payment outcomes SHALL be notified via the x-openregister-notifications dialect — never imperative dispatch

`PaymentRequest` MUST declare `paymentReceived` (state becomes
`captured`) and `paymentFailed` (state becomes `failed`) in
`x-openregister-notifications`, sent as Nextcloud notifications to the
users who may manage the request and to the `shillinq-finance` group.

#### Scenario: Finance hears about a payment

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
