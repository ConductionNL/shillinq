---
status: done
---

# Spec: Booking Email Templates

**Scope:** notification-booking-email-templates
**Tier:** T2 — capability
**Status:** draft
**Applies to:** Nextcloud Booking

## Purpose

Declared templates for automated booking emails: confirmation,
reminder, cancellation. Operators customize branding (logo, colors,
footer) and template text without code access. Templates integrate
with OR's notification engine for dispatch on booking lifecycle
events.

## Data Model



### BookingConfirmationTemplate

Email template sent immediately upon booking creation.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| id | string | Yes | Unique template identifier |
| name | string | Yes | Human-readable template name |
| status | enum | Yes | `draft` \| `published` \| `archived` |
| subjectLine | string | Yes | Email subject; supports {{ variables }} |
| htmlBody | string | Yes | HTML email body (inline styles only) |
| plainTextBody | string | Yes | Plain-text fallback |
| logoUri | string | No | URL to organization logo image |
| accentColor | string | No | Hex color code for branding (e.g., #0066cc) |
| footerText | string | No | Custom footer text (address, contact, legal) |
| createdAt | datetime | Yes | Template creation timestamp |
| updatedAt | datetime | Yes | Last modification timestamp |
| activatedAt | datetime | No | When template was first published |

**Relations:**
- Contains variable bindings (implicit via {{}} placeholders in text)

### BookingReminderTemplate

Email template sent N hours before booking start.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| id | string | Yes | Unique template identifier |
| name | string | Yes | Human-readable template name |
| status | enum | Yes | `draft` \| `published` \| `archived` |
| hoursBeforeBooking | integer | Yes | Hours before start to send reminder (e.g., 24, 2, 1) |
| subjectLine | string | Yes | Email subject; supports {{ variables }} |
| htmlBody | string | Yes | HTML email body (inline styles only) |
| plainTextBody | string | Yes | Plain-text fallback |
| logoUri | string | No | URL to organization logo image |
| accentColor | string | No | Hex color code for branding |
| footerText | string | No | Custom footer text |
| createdAt | datetime | Yes | Template creation timestamp |
| updatedAt | datetime | Yes | Last modification timestamp |
| activatedAt | datetime | No | When template was first published |

**Relations:**
- Contains variable bindings (implicit)

### BookingCancellationTemplate

Email template sent when booking is cancelled.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| id | string | Yes | Unique template identifier |
| name | string | Yes | Human-readable template name |
| status | enum | Yes | `draft` \| `published` \| `archived` |
| subjectLine | string | Yes | Email subject; supports {{ variables }} |
| htmlBody | string | Yes | HTML email body (inline styles only) |
| plainTextBody | string | Yes | Plain-text fallback |
| logoUri | string | No | URL to organization logo image |
| accentColor | string | No | Hex color code for branding |
| footerText | string | No | Custom footer text |
| cancellationReasonRequired | boolean | No | Whether booking cancellation reason is included in template variables |
| createdAt | datetime | Yes | Template creation timestamp |
| updatedAt | datetime | Yes | Last modification timestamp |
| activatedAt | datetime | No | When template was first published |

**Relations:**
- Contains variable bindings (implicit)

## Template Variables

All templates support variable substitutions via `{{ booking.<field> }}`,
`{{ recipient.<field> }}` and `{{ system.appName }}` in subject and body
fields. `booking.<field>` reads any field of the booking object it is
rendered for, so the names below are the booking fields a template author
usually uses (`BookingNotificationService::renderTemplate`). A date can be
formatted with a filter: `{{ booking.startTime | date('d M Y') }}`.

### Standard Variables (all templates)

| Variable | Type | Example | Description |
|----------|------|---------|-------------|
| `{{ booking.customerName }}` | string | "Jan van der Berg" | Customer full name |
| `{{ booking.bookingRef }}` | string | "BK20260521001" | Booking reference/ID |
| `{{ booking.bookingDate }}` | date | "21 mei 2026" | Booking date in locale format |
| `{{ booking.bookingTime }}` | time | "14:30" | Booking start time in locale format |
| `{{ booking.bookingLocation }}` | string | "Kantoor Amsterdam, Kamer 3" | Physical or virtual location |
| `{{ booking.organizationName }}` | string | "Example BV" | Organization/business name |

### Reminder-Specific Variables

| Variable | Type | Example | Description |
|----------|------|---------|-------------|
| `{{ booking.hoursUntilBooking }}` | integer | "24" | Hours until booking start (calculated) |

### Cancellation-Specific Variables (if reason included)

| Variable | Type | Example | Description |
|----------|------|---------|-------------|
| `{{ booking.cancellationReason }}` | string | "Operator requested cancellation" | Reason for cancellation (optional) |

Variables are substituted when the notification is rendered. A variable
the booking does not carry is rendered as an empty string.

## Requirements

### Requirement: REQ-BET-001: Template CRUD operations

The system SHALL satisfy this requirement: Template CRUD operations.

#### Scenario: Create a new confirmation template
@e2e exclude covered in part by tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testFragmentDeclaresThreeTemplateSchemas and ::testLifecycleDraftPublishedArchived (phpunit: the three template schemas require their name, subject and bodies and declare the logo, accent colour and footer, and every one starts in `draft`); the admin form and the template list are not asserted


**GIVEN** an operator accessing the Confirmation Templates admin
page,
**WHEN** the operator clicks "Create New Template" and fills in:
- Template name: "Welcome Booking Confirmation"
- Subject: "Boeking bevestigd: {{ booking.bookingRef }}"
- HTML body: `<h1>Hallo {{ booking.customerName }}</h1>...`
- Plain-text body: "Hallo {{ booking.customerName }}..."
- Logo URI: "https://cdn.example.org/logo.png"
- Accent color: "#0066cc"
- Footer: "© 2026 Example BV, Postbus 123, Amsterdam"
**THEN** the template is saved with status `draft` and shows in the
template list.

### Requirement: REQ-BET-002: Template lifecycle — draft to published

The system SHALL satisfy this requirement: Template lifecycle — draft to published.

#### Scenario: Publish a template from draft

**GIVEN** a template in status `draft`,
**WHEN** the operator clicks "Publish",
**THEN** the template status changes to `published` and
`activatedAt` is set to current timestamp. Published templates are
available for dispatch.

@e2e exclude covered by tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testLifecycleDraftPublishedArchived (phpunit), which asserts the draft to published transition on all three template schemas; that `activatedAt` is set on publish is not asserted

### Requirement: REQ-BET-003: Template lifecycle — published to archived

The system SHALL satisfy this requirement: Template lifecycle — published to archived.

#### Scenario: Archive an active template

**GIVEN** a template in status `published`,
**WHEN** the operator clicks "Archive",
**THEN** the template status changes to `archived`. New emails are
not dispatched using archived templates; existing instances remain
visible in history.

@e2e exclude covered by tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testLifecycleDraftPublishedArchived (phpunit), which asserts the published to archived transition on all three template schemas; that an archived template is not dispatched is not asserted

### Requirement: REQ-BET-004: Variable rendering in email subject and body

The system SHALL satisfy this requirement: Variable rendering in email subject and body.

#### Scenario: Dispatch confirmation with variables substituted
@e2e exclude covered by tests/Unit/Service/BookingNotificationServiceTest.php::testAConfirmationIsRenderedFromTheBookingFields (phpunit: the subject and the body render with the booking's reference, name, date and time substituted); sending the rendered email is REQ-BET-010's scenario

**GIVEN** a published `BookingConfirmationTemplate` with:
- Subject: `"Boeking bevestigd: {{ booking.bookingRef }}"`
- Body: `"Hallo {{ booking.customerName }}, uw boeking op {{ booking.bookingDate }} om {{ booking.bookingTime }} is geconfirmeerd."`
**WHEN** the template is rendered for a booking with:
  - `customerName`: "Femke Jansen"
  - `bookingRef`: "BK20260521042"
  - `bookingDate`: "22 mei 2026"
  - `bookingTime`: "10:00"
**THEN** the rendered email subject is:
  `"Boeking bevestigd: BK20260521042"`
and the body begins:
  `"Hallo Femke Jansen, uw boeking op 22 mei 2026 om 10:00 is geconfirmeerd."`

### Requirement: REQ-BET-005: Reminder template timing configuration

The system SHALL satisfy this requirement: Reminder template timing configuration.

#### Scenario: Send reminder 24 hours before booking
@e2e exclude covered in part by tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testReminderHasHoursBeforeBooking (phpunit: the reminder schema requires an integer `hoursBeforeBooking` of at least 0); no test computes the send time from it or dispatches at once when that time has passed, and the reminder job scenario of REQ-BET-011 below has no test either


**GIVEN** a published `BookingReminderTemplate` with `hoursBeforeBooking: 24`,
**WHEN** a booking is scheduled for "2026-05-22 14:00" and the system
time is "2026-05-21 14:05",
**THEN** the reminder email is queued for dispatch at "2026-05-21 14:00"
(24 hours before). If queued time has already passed, dispatch
immediately.

### Requirement: REQ-BET-006: Plain-text fallback for email clients

The system SHALL satisfy this requirement: Plain-text fallback for email clients.

#### Scenario: Email client without HTML rendering falls back to plain-text
@e2e exclude spec drift: tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testCalculationsDeclareRenderedFields (phpunit) proves the schemas declare a rendered HTML body and a rendered plain-text body, but `NotificationMailer` sends only `setPlainBody()` and never an HTML part, so no client chooses between them until the mailer sends both or the spec says plain text only


**GIVEN** a template with:
- HTML body: `"<h1>Hallo {{ booking.customerName }}</h1><p>Uw boeking is bevestigd.</p>"`
- Plain-text body: `"Hallo {{ booking.customerName }}\nUw boeking is bevestigd."`
**WHEN** dispatched to an email client that does not support HTML
(or HTML rendering disabled),
**THEN** the plain-text body is displayed instead.

### Requirement: REQ-BET-007: Branding customization per template

The system SHALL satisfy this requirement: Branding customization per template.

#### Scenario: Apply different logos and colors to different template types
@e2e exclude covered in part by tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testFragmentDeclaresThreeTemplateSchemas (phpunit: each of the three template schemas declares its own `logoUri` and `accentColor`); no test renders an email with them, and the plain-text mail the service sends today carries neither


**GIVEN** three templates: Confirmation, Reminder, Cancellation,
**WHEN** the Confirmation template has:
- Logo: "https://cdn.example.org/logo-standard.png"
- Accent color: "#0066cc"
and the Cancellation template has:
- Logo: "https://cdn.example.org/logo-partner.png"
- Accent color: "#cc0000"
**THEN** rendered emails show the respective logos and colors without
requiring three separate organizational branding profiles.

### Requirement: REQ-BET-008: Template version management (draft vs published)

The system SHALL satisfy this requirement: Template version management (draft vs published).

#### Scenario: Update a published template as draft; keep current live
@e2e exclude no test: the lifecycle (tests/Unit/Service/BookingEmailTemplatesFragmentTest.php::testLifecycleDraftPublishedArchived) has no clone-to-draft transition, and nothing in lib/ picks which version is active for dispatch, so the scenario cannot be asserted until the spec or the code defines it


**GIVEN** a published `BookingConfirmationTemplate` (v1),
**WHEN** the operator creates a new version (clones to draft) and
modifies text and branding,
**THEN** the new draft version is independent; the original published
v1 remains active for dispatch until the new version is published.
At publication, the system uses the new version for future dispatches.

### Requirement: REQ-BET-009: Cancellation template with optional reason

The system SHALL satisfy this requirement: Cancellation template with optional reason.

#### Scenario: Include booking cancellation reason in email
@e2e exclude covered by tests/Unit/Service/BookingNotificationServiceTest.php::testACancellationNamesItsReason (phpunit: the cancellation body renders the booking's reference and its reason); that `cancellationReasonRequired` refuses a cancellation without a reason is not asserted

**GIVEN** a `BookingCancellationTemplate` with:
- `cancellationReasonRequired: true`
- Body: `"Uw boeking {{ booking.bookingRef }} is geannuleerd.\nReden: {{ booking.cancellationReason }}"`
**WHEN** a booking is cancelled with reason "Customer requested",
**THEN** the email shows:
`"Uw boeking BK20260521042 is geannuleerd.\nReden: Customer requested"`

### Requirement: REQ-BET-010: Integration with OR notification engine

The system SHALL satisfy this requirement: Integration with OR notification engine.

#### Scenario: Template dispatch via OR notification abstraction
@e2e exclude covered in part by tests/Unit/Service/BookingNotificationServiceTest.php::testADispatchFallsBackPerChannelAndAuditsTheOutcome (phpunit: a rendered notification goes out per channel through the mailer or openconnector and the outcome is audited); that the trigger is a `booking.confirmed` event consulted by OpenRegister's notification engine is not asserted


**GIVEN** a published template and a booking event trigger,
**WHEN** the booking system emits a "booking.confirmed" event,
**THEN** OR's notification engine consults the active
`BookingConfirmationTemplate`, renders it with booking variables,
and dispatches the email to the customer via configured email
provider (no direct SMTP calls from app code).

## Non-Functional Requirements

### NFR-BET-001: Email rendering

Email templates use conservative HTML: inline styles only, no
external CSS, no JavaScript. Supported HTML elements limited to
commonly rendered subset (div, p, h1-h6, a, img, table, ul, ol, li,
br, span, strong, em).

### NFR-BET-002: Subject line length

Email subject lines are limited to 78 characters (including variable
substitutions) for cross-client compatibility.

### NFR-BET-003: Template body size

Email body (HTML + plain-text) is limited to 102 KB to comply with
SMTP size limits and reduce bounce risk.

### NFR-BET-004: Branding asset loading

Logo images are loaded from CDN or document-store URI; inline
base64-encoded images are not used (to keep email size small and
support updates without resending).

### NFR-BET-005: Locale-aware variable formatting

Date/time variables ({{ booking.bookingDate }}, {{ booking.bookingTime }}) are
formatted according to the system locale or customer language
preference (resolved during implementing cycle).

## Open Questions

1. **Reminder template multiplicity** — can an operator configure
   multiple reminder templates (2h, 24h, 1h before)?
2. **Template preview/test render** — how operators test templates
   before publication (mock variables).
3. **Email provider abstraction** — OR's notification engine details
   (SMTP vs service abstraction).

### Requirement: A booking reminder mail leaves at its configured time (REQ-BET-011)

The reminder job SHALL render the reminder template for each appointment that reaches its reminder time and SHALL send it through Nextcloud's mailer, recording the send on the appointment.

#### Scenario: A reminder goes out a day before
@e2e exclude a background job, listener or scheduled run with no screen of its own

- **GIVEN** a reminder template set to 24 hours before and an appointment on 3 December at 10:00
- **WHEN** the reminder job runs on 2 December after 10:00
- **THEN** the customer receives the reminder and the appointment records it
