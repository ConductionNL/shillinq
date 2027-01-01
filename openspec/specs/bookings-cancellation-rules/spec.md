---
status: done
---

# Spec: Booking Cancellation Rules

**Status:** proposed
**Scope:** nextcloud-bookings
**Tier:** T1 (phase 2)
**Depends on:** `bookings-create-appointment` (approved), `bookings-service-catalog` (approved)

## Purpose

This specification defines the `CancellationPolicy` register and extends the `Appointment` register with cancellation fields, enabling operators to enforce minimum-notice policies, late-cancellation fees, and no-show charges. All requirements use RFC 2119 language (MUST, SHOULD, MAY).

---

## Requirements


### Requirement: CancellationPolicy Register Definition

The `CancellationPolicy` register MUST be declared in `lib/Settings/bookings_register.json` with the following schema:

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| policyId | string | Yes | Unique policy identifier |
| name | string | Yes | Human-readable policy name |
| description | string | No | Policy description (displayed to customers) |
| minNoticeDays | integer | Yes | Minimum days notice for free cancellation (0 = same-day) |
| rescheduleWindowDays | integer | Yes | Days after service start to allow rescheduling |
| lateFeeBrackets | array | Yes | Bracket array: [{daysBeforeStart, feeType, feeAmount}, ...] |
| noShowFee | number | Yes | Fee percentage or fixed amount for no-show (in €, as integer cents) |
| cardHoldRequired | boolean | No | Whether card hold is required (default: false) |
| refundPolicy | enum | Yes | One of: card_reversal, store_credit, none |
| status | enum | Yes | One of: active, archived |
| linkedService | string | No | FK to Service.serviceId (T2+) |

**Schema Type**: OpenRegister-managed; relations: CancellationPolicy → Service (optional, T2)

#### Scenario: Create a Cancellation Policy
@e2e exclude covered in part by tests/Unit/Service/BookingsCancellationRulesFragmentTest.php::testDeclaresCancellationPolicySchema and ::testSeedsExamplePolicies (phpunit): the schema and its seeded policies exist. The create call and its audit entry are OpenRegister's generic objects API, which this app does not wrap, so there is no shillinq code to test.

- **GIVEN** an operator with admin permissions
- **WHEN** they POST to `/ocs/v2.php/apps/openregister/api/objects/bookings/CancellationPolicy` with valid policy data (all required fields)
- **THEN** the policy is persisted to the register and receives a unique policyId
- **AND** the policy appears in the admin policy list with status "active"
- **AND** audit trail records the creation with actor name and timestamp

#### Scenario: Update a Cancellation Policy
@e2e exclude not covered, spec drift: the update and its audit entry are OpenRegister's generic objects API, and no lib/ class snapshots a policy onto an appointment at creation (`CancellationService` and `NoShowFeeCaptureService` only read `appliedPolicy`), so "historical appointments preserve their original policy snapshot" has no code behind it.

- **GIVEN** an active `CancellationPolicy` with ID "policy-yoga"
- **WHEN** an operator updates `lateFeeBrackets` from 20% to 25%
- **THEN** the policy is updated in the register
- **AND** the change is audit-logged
- **AND** future appointments use the new brackets; historical appointments preserve their original policy snapshot

#### Scenario: List All Policies

- **GIVEN** an operator viewing the admin Cancellation Policies page
- **WHEN** they load the policy list
- **THEN** all active policies are displayed with name, minNoticeDays, and noShowFee visible
- **AND** archived policies are available via a filter

---

### Requirement: Appointment Schema Extensions

The `Appointment` register (from `bookings-create-appointment`) MUST be extended with the following fields:

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| cancelledAt | datetime (ISO 8601 UTC) | No | Timestamp when appointment was cancelled |
| cancelledReason | enum | No | One of: customer_request, double_booked, schedule_conflict, payment_issue, no_show, other |
| appliedPolicy | json or relation | Yes (on create) | Snapshot of the `CancellationPolicy` applied at creation time (policy version + brackets) |
| refundAmount | number | No | Amount eligible for refund (in €, as integer cents); set at cancellation |
| refundStatus | enum | No | One of: pending, processed, failed, cancelled (default: pending on cancellation) |
| refundedAt | datetime (ISO 8601 UTC) | No | Timestamp when refund was completed (phase 3) |

**Schema Type**: Extension of existing `Appointment` register; no breaking changes

#### Scenario: Appoint Receives a Cancellation Policy at Creation
@e2e exclude not covered, spec drift: no lib/ class looks up the applicable policy and writes it to `Appointment.appliedPolicy` at creation; `CancellationService` and `NoShowFeeCaptureService` read `appliedPolicy` but nothing sets it, and the confirmation email does not carry the policy terms.

- **GIVEN** a customer creates an appointment for "Yoga Class" service
- **WHEN** the appointment is persisted via POST /appointments
- **THEN** the system looks up the applicable `CancellationPolicy` (global or service-specific, phase 2 = global)
- **AND** the policy is stored in `Appointment.appliedPolicy` as a versioned snapshot (id, brackets, fees at creation time)
- **AND** the customer receives the policy terms in the confirmation email (phase 3)

@e2e exclude covered by tests/Unit/Service/CancellationPolicySnapshotTest.php::testTheActivePolicyOfTheAdministrationIsRead (phpunit)

#### Scenario: Appointment is Cancelled Within Notice Period

- **GIVEN** an `Appointment` with `appliedPolicy` containing `minNoticeDays: 2` and `startTime: 2026-05-28T14:00:00Z`
- **WHEN** the appointment is cancelled on 2026-05-26T10:00:00Z (>2 days before start)
- **THEN** `refundAmount = appointmentCost * (100% - 0%)` (full refund)
- **AND** `refundStatus = pending`
- **AND** `cancelledReason` is set to the reason supplied
- **AND** `cancelledAt = 2026-05-26T10:00:00Z`

@e2e exclude covered by tests/Unit/Service/CancellationServiceTest.php::testACancellationWithinTheNoticePeriodSnapshotsAFullPendingRefund (phpunit)

#### Scenario: Appointment is Cancelled After Notice Period
@e2e exclude covered by tests/Unit/Service/CancellationServiceTest.php::testInitiateCancellationSnapshotsFields (phpunit)

- **GIVEN** an `Appointment` with `appliedPolicy` containing brackets `[{daysBeforeStart: 2, fee: 0%}, {daysBeforeStart: 0, fee: 20%}]` and `startTime: 2026-05-28T14:00:00Z` and `appointmentCost: €100`
- **WHEN** the appointment is cancelled on 2026-05-27T10:00:00Z (~28 hours before start)
- **THEN** the matching bracket is `{daysBeforeStart: 0, fee: 20%}` (closest bracket with daysBeforeStart <= 1)
- **AND** `refundAmount = €100 - (20% × €100) = €80`
- **AND** `refundStatus = pending`
- **AND** `cancelledAt = 2026-05-27T10:00:00Z`

---

### Requirement: Cancellation Service Layer

A new `CancellationService.php` MUST be created with the following public methods:

- `calculateRefund(Appointment $appointment): int` — returns refund amount in cents given the appointment and its appliedPolicy
- `validateCancellation(Appointment $appointment): ValidationResult` — checks whether cancellation is allowed (not already cancelled, etc.)
- `initiateCancellation(Appointment $appointment, string $reason): Appointment` — updates appointment with cancelledAt, cancelledReason, refundAmount, refundStatus; logs audit trail

#### Scenario: Fee Calculation with Fixed-Amount Bracket
@e2e exclude covered by tests/Unit/Service/CancellationServiceTest.php::testFixedFeeBracket (phpunit)

- **GIVEN** a `CancellationPolicy` with bracket `{daysBeforeStart: 0, feeType: "fixed", feeAmount: 5000}` (€50)
- **WHEN** `calculateRefund()` is called with an €100 appointment cancelled 6 hours before start
- **THEN** the method returns €5000 (€50 refund; €50 fee deducted)

#### Scenario: No Refund for Too-Late Cancellation
@e2e exclude covered by tests/Unit/Service/CancellationServiceTest.php::testNoRefundForFullFeeBracket (phpunit)

- **GIVEN** a `CancellationPolicy` with bracket `{daysBeforeStart: 0, feeType: "percentage", feeAmount: 100}` (100% fee)
- **WHEN** `calculateRefund()` is called for an appointment cancelled 1 hour before start
- **THEN** the method returns €0 (no refund; full amount forfeited)

#### Scenario: Validate Cancellation Prevents Double-Cancellation
@e2e exclude covered in part by tests/Unit/Service/CancellationServiceTest.php::testValidateRejectsAlreadyCancelled (phpunit): validation fails with the message, but no controller maps the refusal to HTTP 409 yet

- **GIVEN** an `Appointment` with `cancelledAt` already set (previously cancelled)
- **WHEN** `validateCancellation()` is called
- **THEN** validation fails with error "Appointment already cancelled"
- **AND** the cancellation request returns HTTP 409 Conflict

---

### Requirement: Admin Cancellation Interface

An admin Vue component `src/components/AppointmentCancel.vue` MUST be created with the following features:

1. **Appointment Display** — shows appointment details (customer, service, start time, appointment cost)
2. **Policy Display** — shows the applied policy (minNoticeDays, lateFeeBrackets, noShowFee) in plain language
3. **Fee Calculation** — displays calculated refund amount and fee breakdown (e.g., "€80 refund | €20 fee (20%)")
4. **Reason Selection** — dropdown with cancellation reasons: customer_request, double_booked, schedule_conflict, payment_issue, no_show, other
5. **Confirmation** — "Confirm Cancellation" and "Cancel" buttons; confirmation modal with final fee display
6. **Audit Trail** — after cancellation, shows "Cancelled by [admin name] at [time]" and logs to audit trail

#### Scenario: Admin Cancels an Appointment
@e2e exclude covered in part by tests/Unit/Service/CancellationServiceTest.php::testInitiateCancellationSnapshotsFields (phpunit): the service sets `cancelledAt`, `cancelledReason`, `refundAmount` and `refundStatus = pending`. Spec drift: no admin cancel modal, list action or controller calls the service (src/ has no cancellation view), so the modal and the audit entry do not exist.

- **GIVEN** an admin on the Appointments list viewing a confirmed appointment
- **WHEN** they click "Cancel Appointment" on an appointment scheduled 12 hours away
- **THEN** a modal opens showing: customer name, service, start time, cost, applied policy (48h notice, 20% late fee), and calculated refund (€80)
- **AND** they select reason "double_booked" and click "Confirm Cancellation"
- **THEN** the appointment is updated with `cancelledAt`, `cancelledReason`, `refundAmount`, `refundStatus = pending`
- **AND** the list updates to show the appointment as "Cancelled"
- **AND** an audit log entry is created

@e2e exclude covered by tests/vitest/CancelAppointmentModal.spec.js and tests/Unit/Controller/AppointmentCancelControllerTest.php::testACancellationIsSavedAndAttributedToTheCaller (vitest, phpunit)

---

### Requirement: Customer Self-Service Cancellation

A customer view `src/views/PortalCancellation.vue` MUST be created with:

1. **Upcoming Appointments List** — shows customer's future appointments with service, date/time, cost
2. **Cancel Action** — click-to-cancel button on each appointment
3. **Policy Disclosure** — modal shows policy terms, calculated refund, and cancellation deadline
4. **Confirmation** — customer confirms cancellation; modal asks reason (customer_request, schedule_conflict, other)
5. **Success Message** — "Appointment cancelled. Refund: €80 (pending). You will receive confirmation via email."
6. **Protection Against Late Cancellation** — if cancellation is too late (within minNoticeDays), modal shows a warning: "This cancellation is within our X-hour cancellation deadline. A €50 cancellation fee will apply."

#### Scenario: Customer Cancels with Full Refund
@e2e exclude covered in part by tests/Unit/Service/CancellationServiceTest.php::testFullRefundWhenCancelledWithinNotice (phpunit): a cancellation outside the notice period refunds the full cost. Spec drift: src/ has no customer portal cancellation view, so the modal, the success message and the confirmation email do not exist.

- **GIVEN** a customer on the self-service portal viewing their appointment (Yoga Class, 5 days away, €100)
- **WHEN** they click "Cancel" on the appointment
- **THEN** a modal appears: "Cancel Yoga Class? Policy: 48-hour cancellation notice. Refund: €100 (full refund)"
- **AND** they select reason "schedule_conflict" and click "Confirm"
- **THEN** the appointment status changes to "Cancelled"
- **AND** a success message appears: "Appointment cancelled. Refund: €100 (pending). Confirmation email sent to [customer email]."

#### Scenario: Customer Cancels Too Late (Late Fee Applied)
@e2e exclude covered in part by tests/Unit/Service/CancellationServiceTest.php::testPartialRefundWhenCancelledAfterNotice (phpunit): a late cancellation applies the bracket fee to the refund. Spec drift: src/ has no customer portal cancellation view, so the warning text before confirmation does not exist.

- **GIVEN** a customer with an appointment 12 hours away (Policy: 48h notice, 20% late fee, €100 cost)
- **WHEN** they cancel
- **THEN** the modal shows: "⚠️ This cancellation is within 48 hours. A €20 late-cancellation fee will apply. Refund: €80"
- **AND** upon confirmation, the appointment is marked as "Cancelled" with refund €80 (pending)

---

### Requirement: REST API Cancellation Endpoint

The `AppointmentApiController.php` MUST be extended with a DELETE handler:

**Endpoint**: `DELETE /ocs/v2.php/apps/bookings/api/v1/appointments/{appointmentId}`

**Request Body** (optional):
```json
{
  "reason": "customer_request",
  "notes": "Had to reschedule due to work conflict"
}
```

**Response (200 OK)**:
```json
{
  "appointmentId": "apt-12345",
  "status": "cancelled",
  "cancelledAt": "2026-05-27T10:00:00Z",
  "refundAmount": 8000,
  "refundStatus": "pending",
  "refundedAt": null
}
```

**Response (409 Conflict)** — if already cancelled:
```json
{
  "error": "Appointment already cancelled",
  "cancelledAt": "2026-05-26T14:30:00Z"
}
```

#### Scenario: Cancel via REST API
@e2e exclude not covered, spec drift: appinfo/routes.php has no `DELETE /api/v1/appointments/{appointmentId}`; the only appointment routes are confirm, resend-confirmation and no-show, so no request cancels an appointment and no API client is recorded.

- **GIVEN** an authenticated client with permission to cancel appointments
- **WHEN** they send `DELETE /ocs/v2.php/apps/bookings/api/v1/appointments/apt-12345` with reason "customer_request"
- **THEN** the appointment is cancelled and a 200 response with full cancellation details is returned
- **AND** audit trail records the API client and cancellation details

@e2e exclude API-only route, covered by tests/Unit/Controller/AppointmentCancelControllerTest.php::testACancellationIsSavedAndAttributedToTheCaller (phpunit)

---

### Requirement: Refund Status Tracking

The `Appointment` MUST track refund lifecycle via `refundStatus`:

- `pending` — cancellation initiated; refund not yet processed (set immediately on cancellation)
- `processed` — refund completed; amount has been returned (set by phase 3 payment flow)
- `failed` — refund attempt failed; customer must contact support (set by phase 3 payment flow on error)
- `cancelled` — refund was cancelled (reserved for edge cases where customer re-requests cancellation)

#### Scenario: Refund Status Transitions
@e2e exclude not covered, spec drift: `CancellationService` declares the `processed` and `failed` refund statuses as constants, but no code moves a refund to them or sets `refundedAt`, and no "Refund Processed" or "Refund Failed" email exists. The withdrawal flow's own refund handling is covered by tests/Unit/Service/WithdrawalWithdrawTest.php.

- **GIVEN** an appointment cancelled with `refundStatus = pending`
- **WHEN** phase 3 payment integration processes the refund
- **THEN** `refundStatus = processed` and `refundedAt` is set
- **AND** the customer receives a "Refund Processed" email
- **OR IF** the refund fails (card declined, account closed, etc.)
- **THEN** `refundStatus = failed` and an email is sent: "Refund Failed — Please contact support"

@e2e exclude covered by tests/Unit/Service/Booking/AppointmentRefundPayerTest.php::testAPaidRefundIsProcessed and ::testARefusedRefundFails (phpunit)

---

### Requirement: Audit Trail Integration

Every cancellation MUST log an audit trail entry via OpenRegister's audit mechanism:

- **Actor**: The user/system that initiated the cancellation (admin name or "customer [email]")
- **Action**: "cancelled"
- **Before**: Full `Appointment` object before cancellation
- **After**: Full `Appointment` object after cancellation (with cancelledAt, cancelledReason, refundAmount set)
- **Timestamp**: ISO 8601 UTC
- **Reason**: (if supplied)

#### Scenario: Audit Trail for Admin Cancellation
@e2e exclude not covered, spec drift: `CancellationService` writes no audit entry, and there is no admin cancellation to attribute to an actor; only the withdrawal flow calls the service.

- **GIVEN** admin "John Doe" cancels appointment "apt-12345" with reason "double_booked"
- **WHEN** the cancellation is persisted
- **THEN** audit trail entry is created:
  - Actor: "John Doe"
  - Action: "cancelled"
  - Reason: "double_booked"
  - Before: Full appointment (not cancelled)
  - After: Full appointment (cancelled, refundAmount=€80, refundStatus=pending)
- **AND** the entry is queryable via `/ocs/v2.php/apps/openregister/api/auditTrail?objectId=apt-12345`

---

### Requirement: Cancellation Cannot be Undone (Immutability)

Once `Appointment.cancelledAt` is set, the appointment MUST be considered immutable with respect to cancellation:

- **MUST NOT** allow a second cancellation (return 409 Conflict)
- **MUST NOT** allow uncancellation (no "restore" endpoint in phase 2)
- **MAY** (phase 2+) allow rescheduling of a cancelled appointment into a new time slot (separate spec)

#### Scenario: Prevent Double-Cancellation
@e2e exclude covered in part by tests/Unit/Service/CancellationServiceTest.php::testInitiateCancellationThrowsOnAlreadyCancelled (phpunit): the service refuses a second cancellation, but no controller maps the refusal to HTTP 409 yet

- **GIVEN** an appointment already cancelled (cancelledAt = "2026-05-26T14:00:00Z")
- **WHEN** someone attempts to cancel it again
- **THEN** the request returns 409 Conflict: "Appointment already cancelled at 2026-05-26T14:00:00Z"
- **AND** no second cancellation is recorded

@e2e exclude covered by tests/Unit/Controller/AppointmentCancelControllerTest.php::testASecondCancellationAnswers409 (phpunit)

---

### Requirement: Manifest and Navigation

The `src/manifest.json` MUST be updated with:

1. **Cancellation Policies Admin Section** — new navigation item under "Settings": "Cancellation Policies" → `/apps/bookings/admin/cancellation-policies`
2. **Appointment List Action** — add "Cancel" button to appointment rows in the admin dashboard
3. **Customer Portal Link** — if not already present, add customer-accessible "My Bookings" → includes "Cancel" option

#### Scenario: Admin Navigates to Cancellation Policies

- **GIVEN** an admin logged into Nextcloud Bookings
- **WHEN** they click Bookings > Settings > Cancellation Policies
- **THEN** the Cancellation Policy Manager opens, showing all active policies
- **AND** they can create, edit, or archive policies

---

### Requirement: i18n Strings

English (`src/locales/en_US.json`) and Dutch (`src/locales/nl_NL.json`) translations MUST include:

**English:**
```json
{
  "Cancellation": "Cancellation",
  "Cancellation Policy": "Cancellation Policy",
  "Cancellation Fee": "Cancellation Fee",
  "Late Cancellation": "Late Cancellation",
  "No-Show Fee": "No-Show Fee",
  "Minimum Notice": "Minimum Notice",
  "Refund Amount": "Refund Amount",
  "Refund Status": "Refund Status",
  "Cancellation Reason": "Cancellation Reason",
  "Customer Request": "Customer Request",
  "Double Booked": "Double Booked",
  "Schedule Conflict": "Schedule Conflict",
  "Payment Issue": "Payment Issue",
  "No Show": "No Show",
  "Pending": "Pending",
  "Processed": "Processed",
  "Failed": "Failed"
}
```

**Dutch:**
```json
{
  "Cancellation": "Annulering",
  "Cancellation Policy": "Annuleringsbeleid",
  "Cancellation Fee": "Annuleringsgebeur",
  "Late Cancellation": "Laat Annulering",
  "No-Show Fee": "No-Show Tarief",
  "Minimum Notice": "Minimale Opzegtermijn",
  "Refund Amount": "Restitutie",
  "Refund Status": "Restitutiestatus",
  "Cancellation Reason": "Reden voor Annulering",
  "Customer Request": "Klantverzoek",
  "Double Booked": "Dubbel Geboekt",
  "Schedule Conflict": "Conflicterend Schema",
  "Payment Issue": "Betalingsprobleem",
  "No Show": "No-Show",
  "Pending": "In Behandeling",
  "Processed": "Verwerkt",
  "Failed": "Mislukt"
}
```

#### Scenario: Dutch cancellation strings resolve
@e2e exclude not covered, spec drift: l10n/source/nl.json has none of the listed keys ("Refund Status", "Cancellation Fee", "Minimum Notice", "Customer Request", "Late Cancellation"), and no cancellation screen renders them.

- **GIVEN** the app loads with the Dutch locale (`nl_NL`)
- **WHEN** a cancellation screen renders
- **THEN** the listed translation keys resolve to their Dutch values (e.g. "Cancellation" → "Annulering", "Refund Status" → "Restitutiestatus")

---

### Requirement: No-Show Fee Capture (realised by bookings-depth)

The system SHALL provide `OCA\Shillinq\Service\NoShowFeeCaptureService` (invoked from the
ADR-003 `BookingDepthController`, `POST /api/v1/appointments/{id}/no-show`) that, on a
recorded no-show, computes the fee as `round(appointmentCost × noShowFee / 100)` in integer
cents (percentage clamped `[0,100]`, fee clamped to cost) and CAPTURES it through the
`DepositPaymentAdapterInterface` payment-provider rails — `capturePayment()` against an
existing `depositPaymentIntentId` (authorise-now / capture-later card hold) when present,
else a fresh `requestPayment()` charge. When the fee is 0 (no cost / no snapshotted policy /
`noShowFee ≤ 0`) NO provider call SHALL be dispatched. The `Appointment` register is extended
with `noShowFeeAmount`, `noShowFeeStatus` (`none|pending|captured|failed|waived`),
`noShowFeePaymentIntentId`, and `noShowFeeCapturedAt`. This realises the previously
-unenforceable `CancellationPolicy.noShowFee` field.

#### Scenario: No-show charges the defined fee
@e2e exclude covered by tests/Unit/Service/NoShowFeeCaptureServiceTest.php::testNoShowChargesFullDefinedFee (phpunit)

- **GIVEN** an appointment with `appointmentCost = 10000` and `appliedPolicy.noShowFee = 100`
- **WHEN** the no-show is recorded
- **THEN** a `10000`-cent fee is captured through the provider and the appointment is stamped
  `noShowFeeStatus = captured`, `noShowFeeAmount = 10000`, `status = no_show`

#### Scenario: A booking without a defined fee is not charged

- **GIVEN** an appointment whose `appliedPolicy.noShowFee` is 0 or absent
- **WHEN** the no-show is recorded
- **THEN** no provider call is dispatched and `noShowFeeStatus = none`

---

@e2e exclude covered by tests/Unit/Service/NoShowFeeCaptureServiceTest.php::testNoFeeDefinedDoesNotCharge (phpunit)

### Requirement: Shillinq decides whether a booking can still be withdrawn (REQ-SCX-005)

An appointment SHALL be withdrawable when a consumer booked it through the
booking widget, fewer than 14 days have passed since it was booked, it has not
started, and its service is not marked exempt from withdrawal with a named
reason. When it is not withdrawable, the answer MUST carry the reason, and the
portal SHALL show that reason and the ordinary cancellation instead.

#### Scenario: A workshop on a fixed date is exempt
@e2e exclude covered in part by tests/Unit/Service/WithdrawalServiceTest.php::testAnExemptServiceIsRefusedWithItsReason (phpunit): the answer refuses an exempt service and carries its reason. The portal page wording and the offer of the ordinary cancellation are not asserted by any test.

- GIVEN a consumer booked Workshop bloemschikken 12 oktober, marked exempt as a leisure service on a specific date
- WHEN the consumer opens the withdrawal link
- THEN the page says this booking cannot be withdrawn and why, and offers the ordinary cancellation under the cancellation policy

#### Scenario: The withdrawal period has passed
@e2e exclude covered by tests/Unit/Service/WithdrawalServiceTest.php::testTheWithdrawalPeriodHasPassed (phpunit)

- GIVEN an appointment booked through the widget 15 days ago that has not started
- WHEN the consumer opens it in the portal
- THEN the withdraw action is absent and the page says the withdrawal period ended on the date it ended

### Requirement: A withdrawal cancels without a fee, refunds in full and is acknowledged (REQ-SCX-006)

On a confirmed withdrawal shillinq SHALL record a `Withdrawal`, cancel the
appointment with reason withdrawal and no cancellation fee regardless of the
cancellation policy, credit any invoice and refund every payment made for it in
full, and mail an acknowledgement with the date and time of the withdrawal to
the consumer. A refund the payment adapter cannot pay automatically SHALL be
recorded as due with its deadline, 14 days after the withdrawal, and listed for
staff.

#### Scenario: A consumer withdraws a booking with a deposit
@e2e exclude covered by tests/Unit/Service/WithdrawalWithdrawTest.php::testADepositIsRefundedAndTheBookingCancelledWithoutAFee, ::testADormantAdapterRecordsTheRefundAsDue and ::testTheAcknowledgementIsMailedAndRecorded (phpunit)

- GIVEN M. Visser's appointment on 2026-10-15 with a deposit of EUR 25 paid and a cancellation policy that charges 50 percent within 30 days
- WHEN she confirms the withdrawal on 2026-09-24
- THEN the appointment shows cancelled with reason withdrawal and a fee of EUR 0
- AND a refund of EUR 25 is initiated, or listed for staff as due by 2026-10-08
- AND she receives an email acknowledging the withdrawal of 2026-09-24 with its time

## Conformance

This spec conforms to:
- **ADR-031** (Declarative schema) — CancellationPolicy is register-driven with no custom PHP mappers
- **ADR-024** (App manifest) — manifest.json carries all navigation + action definitions
- **RFC 2119** (Requirement language) — MUST/SHOULD/MAY language used throughout

Verification: `openspec validate` exits 0; architecture review confirms no custom schema mappers beyond `CancellationService.php` for business logic.
