---
status: done
---

# Spec: Booking SMS Reminder Channel

**Scope:** notification-booking-sms-reminders
**Tier:** T2 — capability
**Status:** draft
**Applies to:** Nextcloud Booking

## Purpose

Configurable SMS reminder channels for booking reminders with pluggable
provider support (MessageBird, Twilio). Operators configure SMS channel,
select provider, customize message template, set delivery timing and
retry behavior. Channels integrate with OR's notification engine for
SMS dispatch on booking lifecycle events.

## Data Model



### BookingSmsReminderChannel

SMS reminder channel with provider configuration and message template.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| id | string | Yes | Unique channel identifier |
| name | string | Yes | Human-readable channel name |
| status | enum | Yes | `active` \| `inactive` \| `archived` |
| provider | string | Yes | SMS provider: `messagebird` \| `twilio` \| openconnector custom |
| providerConfig | object | Yes | Provider-specific config (API key, account ID, etc.) |
| messageTemplate | string | Yes | SMS message text with {{variables}}; ≤160 chars |
| sendMinutesBefore | integer | Yes | Minutes before booking start to send reminder (e.g., 1440 = 24h) |
| fallbackPhoneNumber | string | No | Default phone number if booking contact unavailable (E.164 format) |
| senderId | string | No | Sender ID/name displayed to recipient (provider-dependent) |
| phoneNumberFormat | string | No | Locale phone format: `e164` (default), `nl_domestic`, etc. |
| retryCount | integer | No | Number of delivery retry attempts (default: 3) |
| retryIntervalSeconds | integer | No | Seconds between retries (default: 300) |
| createdAt | datetime | Yes | Channel creation timestamp |
| updatedAt | datetime | Yes | Last modification timestamp |
| activatedAt | datetime | No | When channel was first activated |

**Relations:**
- Implies variable bindings (implicit via {{}} placeholders in messageTemplate)

## SMS Message Variables

All SMS channels support the following variable substitutions via
`{{variableName}}` syntax in messageTemplate field:

| Variable | Type | Example | Description |
|----------|------|---------|-------------|
| `{{customerName}}` | string | "Jan van der Berg" | Customer full name |
| `{{bookingRef}}` | string | "BK20260521001" | Booking reference/ID |
| `{{bookingDate}}` | date | "21 mei" | Booking date in locale format |
| `{{bookingTime}}` | time | "14:30" | Booking start time in locale format |
| `{{bookingLocation}}` | string | "Kantoor Amsterdam, K3" | Physical or virtual location (truncated if >30 chars) |
| `{{organizationName}}` | string | "Example BV" | Organization/business name (truncated if >20 chars) |
| `{{bookingUrl}}` | uri | "https://example.nl/book/ABC" | Booking confirmation or reschedule URL |

Variables are substituted at dispatch time by OR's notification engine.
Undefined variables rendered as empty string. Variable values exceeding
SMS character limits (e.g., location >30 chars) truncated with ellipsis.

## Requirements

### Requirement: REQ-SMS-001: Channel CRUD operations

The system SHALL satisfy this requirement: Channel CRUD operations.

#### Scenario: Create a new SMS reminder channel

**GIVEN** an operator accessing the SMS Reminder Channels admin page,
**WHEN** the operator clicks "Create New Channel" and fills in:
- Channel name: "SMS Reminders via MessageBird"
- Provider: "messagebird" (dropdown)
- API key: "live_XXXXXXXXXXXX" (securely stored via openconnector)
- Sender ID: "Bookings"
- Send time: "24 hours before booking" (1440 minutes)
- Message template: "Hallo {{customerName}}, herinnering: uw boeking op {{bookingDate}} om {{bookingTime}}. Ref: {{bookingRef}}"
**THEN** the channel is saved with status `active` and shows in the
channel list. Channel is immediately available for booking dispatch.
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testANewChannelIsActiveByDefaultAndTakesTheOfferedProviders (phpunit): a channel is active by default, offers the three providers, names its connector, and the scenario's template fits the 160-character limit; the Create New Channel dialog and the channel list are not asserted

### Requirement: REQ-SMS-002: Channel provider selection via openconnector

The system SHALL satisfy this requirement: Channel provider selection via openconnector.

#### Scenario: Switch SMS provider

**GIVEN** a channel configured with MessageBird,
**WHEN** the operator navigates to channel edit, selects provider
dropdown, and switches to "twilio",
**THEN** the UI requests new Twilio credentials, old credentials
discarded, and channel applies new provider on next send.
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testANewChannelIsActiveByDefaultAndTakesTheOfferedProviders (phpunit), which asserts the provider enum offers messagebird and twilio, and ::testProviderCredentialsAreNotStoredInline, which asserts the channel stores a connector reference and never a credential; the prompt for new credentials and discarding the old ones happen in openconnector and are not asserted here

### Requirement: REQ-SMS-003: Message template validation and character limit

The system SHALL satisfy this requirement: Message template validation and character limit.

#### Scenario: Validate SMS message length
@e2e exclude partly covered by tests/Unit/Service/Sms/SmsTemplateRendererTest.php::testTheLengthIsCountedWithSampleValuesSubstituted (phpunit), which counts the length after substituting the preview values, and tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testMessageTemplateHas160CharLimit (phpunit), which caps the stored template at 160; the on-screen counter and warning are not asserted

**GIVEN** an operator editing the message template,
**WHEN** the operator enters a template: "Hallo {{customerName}}, uw boeking op {{bookingDate}} om {{bookingTime}} in {{bookingLocation}}. Meer info: {{bookingUrl}}",
**THEN** the system displays character count (with sample variable
values substituted) and warns if total exceeds 160 characters. Save is
rejected if template is too long.

### Requirement: REQ-SMS-004: Phone number validation per locale

The system SHALL satisfy this requirement: Phone number validation per locale.

#### Scenario: Validate fallback phone number
@e2e exclude covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testFallbackPhonePatternAcceptsNlAndE164 (phpunit)

**GIVEN** an operator setting fallback phone number,
**WHEN** the operator enters "+31612345678",
**THEN** the system validates E.164 format and NL-specific rules
(starts with +31 or 06), accepts valid number, and rejects invalid
format with error message.

### Requirement: REQ-SMS-005: Delivery scheduling with send time

The system SHALL satisfy this requirement: Delivery scheduling with send time.

#### Scenario: Configure reminder send time
@e2e exclude partly covered by tests/Unit/Service/Sms/SmsReminderRunnerTest.php::testADayAheadChannelRemindsTheBookingTheDayBefore (phpunit): the run looks exactly sendMinutesBefore ahead and sends the booking then; the reminder goes out on the first run inside that window, so the 15-minute tolerance depends on how often the job runs, which is not asserted

**GIVEN** a channel with `sendMinutesBefore: 1440` (24 hours),
**WHEN** a booking is created with start time "2026-05-22 14:30",
**THEN** OR's notification engine schedules SMS dispatch for
"2026-05-21 14:30" (±15 min tolerance window). SMS is sent at
scheduled time if channel is active.

### Requirement: REQ-SMS-006: Channel lifecycle — active to inactive

The system SHALL satisfy this requirement: Channel lifecycle — active to inactive.

#### Scenario: Disable SMS channel temporarily

**GIVEN** a channel in status `active`,
**WHEN** the operator clicks "Disable Channel",
**THEN** the channel status changes to `inactive`. No SMS reminders
are dispatched from this channel. Operator can re-enable by clicking
"Activate Channel" (status back to `active`).

@e2e exclude covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testAChannelCanBeDisabledReenabledAndArchived (phpunit), which asserts the inactive and active transitions; that an inactive channel dispatches nothing is asserted by tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testInactiveChannelIsSkipped (phpunit)

### Requirement: REQ-SMS-007: Channel lifecycle — to archived

The system SHALL satisfy this requirement: Channel lifecycle — to archived.

#### Scenario: Archive a channel

**GIVEN** a channel in status `active` or `inactive`,
**WHEN** the operator clicks "Archive Channel",
**THEN** the channel status changes to `archived`. Channel is removed
from active channel list; previous SMS messages remain in history.
Archived channels cannot be reactivated; operator must create new
channel.

@e2e exclude covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testAChannelCanBeDisabledReenabledAndArchived and ::testLifecycleIsActiveInactiveArchived (phpunit), which assert the archive transitions and none leaving archived; the channel list not showing it is not asserted

### Requirement: REQ-SMS-008: Retry logic for failed SMS sends

The system SHALL satisfy this requirement: Retry logic for failed SMS sends.

#### Scenario: Retry on SMS delivery failure
@e2e exclude the retry is OpenRegister's notification engine against an SMS gateway, which the browser rig cannot run; covered in part by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testSchemaDeclaresRequiredProperties (phpunit), which asserts the channel declares `retryCount` and `retryIntervalSeconds`; that the engine retries after the interval and marks the SMS failed after the last try is not tested here

**GIVEN** a channel with `retryCount: 3` and `retryIntervalSeconds: 300`,
**WHEN** SMS dispatch fails (provider API error, network timeout),
**THEN** OR's notification engine retries send after 300 seconds
(5 minutes). Retry repeats up to 3 times. After 3rd failure, SMS is
marked failed; error logged for operator review.

### Requirement: REQ-SMS-009: Message variable substitution

The system SHALL satisfy this requirement: Message variable substitution.

#### Scenario: Render SMS with booking variables

**GIVEN** an active SMS channel with template:
"Hallo {{customerName}}, boeking {{bookingRef}} op {{bookingDate}} om {{bookingTime}}",
**WHEN** a booking is created for "Jan Jansen" with ref "BK001", date
"21 mei", time "14:30",
**THEN** the system substitutes variables and renders:
"Hallo Jan Jansen, boeking BK001 op 21 mei om 14:30". SMS is sent with
substituted message.

@e2e exclude covered by tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testTheSpecTemplateIsRenderedAndHandedToTheProvider (phpunit)

### Requirement: REQ-SMS-010: Long variable truncation for SMS character limit

The system SHALL satisfy this requirement: Long variable truncation for SMS character limit.

#### Scenario: Truncate long variable values
@e2e exclude covered by tests/Unit/Service/Sms/SmsTemplateRendererTest.php::testTruncatesLongVariables (phpunit)

**GIVEN** an SMS channel with template:
"Hallo {{customerName}}, uw boeking in {{bookingLocation}}. Ref: {{bookingRef}}",
**WHEN** booking location is "Amsterdam Hoofdkantoor, Kamer 3 Zuid-Oost",
**THEN** location is truncated to "Amsterdam Hoofdkantoor, K..." (≤30
chars). Final SMS is "Hallo Jan Jansen, uw boeking in Amsterdam Hoofdkantoor, K.... Ref: BK001".

### Requirement: REQ-SMS-011: Sender ID customization per provider

The system SHALL satisfy this requirement: Sender ID customization per provider.

#### Scenario: Set custom sender ID
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testMessageTemplateHas160CharLimit (phpunit), which caps the sender ID at 11 characters; the example "Bookings2026" is 12 characters and would be refused, and the sender shown on the phone depends on the provider

**GIVEN** an SMS channel with provider MessageBird,
**WHEN** the operator sets `senderId: "Bookings2026"`,
**THEN** SMS messages sent from this channel display "Bookings2026" as
sender (or number, provider-dependent). Operator can change sender ID
without reactivating channel.

### Requirement: REQ-SMS-012: Fallback phone number for missing contact

The system SHALL satisfy this requirement: Fallback phone number for missing contact.

#### Scenario: Use fallback when booking contact unavailable

**GIVEN** a channel with `fallbackPhoneNumber: "+31123456789"` and a
booking with no customer phone number,
**WHEN** SMS dispatch is triggered,
**THEN** SMS is sent to fallback number. If both booking contact and
fallback are missing, the reminder is skipped and nothing is sent. A booking
without a number is normal, not an error, so it is neither logged as a failure
nor retried (REQ-SMS-008).

@e2e exclude covered by SmsReminderDispatcherTest::testUsesFallbackNumber and SmsReminderDispatcherTest::testNoNumberAnywhereIsSkipped (phpunit): a booking without a number is sent to the channel's fallback number, and with no fallback either the result is skipped and nothing is sent

#### Scenario: No number anywhere skips the reminder

**GIVEN** a channel without a fallback number and a booking without a phone
number,
**WHEN** SMS dispatch is triggered,
**THEN** the reminder is skipped, no SMS is sent and no retry is scheduled.

@e2e exclude covered by tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testNoNumberAnywhereIsSkipped (phpunit)

@e2e exclude covered by tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testUsesFallbackNumber and ::testNoNumberAnywhereIsSkipped (phpunit); the second asserts the dispatch is skipped and nothing is sent, not that it fails with a logged error as the scenario says

### Requirement: REQ-SMS-013: Provider credential storage via openconnector

The system SHALL satisfy this requirement: Provider credential storage via openconnector.

#### Scenario: Securely store provider credentials
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testProviderCredentialsAreNotStoredInline (phpunit), which asserts only a connector reference is stored and the block is flagged sensitive, and tests/Unit/Service/Sms/LogSmsProviderAdapterTest.php::testSendLogsMaskedAndReturnsPending (phpunit); the masked display in the admin UI is not asserted

**GIVEN** an operator configuring MessageBird API key "live_XXXXX",
**WHEN** the operator saves channel,
**THEN** credentials are stored via openconnector (centralized,
encrypted, not in Nextcloud schema). Credentials never exposed in logs
or admin UI (masked as "●●●●●●").

### Requirement: REQ-SMS-014: Test send for channel validation

The system SHALL satisfy this requirement: Test send for channel validation.

#### Scenario: Send test SMS before activation

**GIVEN** a channel in draft/configuration state,
**WHEN** the operator clicks "Send Test SMS" with phone "+316...",
**THEN** the system renders template with mock variables
(customerName: "Test Customer", bookingRef: "TEST001", etc.) and sends
test SMS. Operator sees success or failure message.
@e2e exclude not built: no action or endpoint sends a test SMS from a channel in configuration (found by searching lib/ and src/, 27 Dec 2026), so the scenario waits for a story that builds it

### Requirement: REQ-SMS-015: Channel manifest entry and admin navigation

The system SHALL satisfy this requirement: Channel manifest entry and admin navigation.

#### Scenario: Navigate to SMS Reminder Channels admin
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testManifestExposesSmsChannelPagesAndMenu (phpunit), which asserts the index and detail pages and the menu entry; the menu sits in Shillinq, not in Nextcloud Booking settings as the scenario says

**GIVEN** an operator logged in with booking admin permissions,
**WHEN** the operator navigates to Nextcloud Booking settings,
**THEN** a new "SMS Reminder Channels" menu item is visible. Clicking
opens the channel list and admin interface.

### Requirement: REQ-SMS-016: Audit trail for channel changes

The system SHALL satisfy this requirement: Audit trail for channel changes.

#### Scenario: Track channel configuration changes

**GIVEN** a channel edited (e.g., sender ID changed),
**WHEN** the operator saves changes,
**THEN** a change is recorded in audit trail (timestamp, operator,
field changed, old value, new value). Audit trail visible in channel
detail history.
@e2e exclude not asserted: the channel schema declares no audit trail of its own, and the change history an edit leaves is OpenRegister's generic object audit trail, which a shillinq unit test cannot run

### Requirement: REQ-SMS-017: Multi-channel support (multiple SMS providers)

The system SHALL satisfy this requirement: Multi-channel support (multiple SMS providers).

#### Scenario: Create fallback SMS channel

**GIVEN** an operator already has MessageBird channel active,
**WHEN** the operator creates a second channel with Twilio as
fallback provider,
**THEN** both channels exist independently. Booking dispatch uses
primary channel; if dispatch fails, future booking-lifecycle
integration can try fallback channel.
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testTwoChannelsWithDifferentProvidersAreIndependent (phpunit): the two seed channels differ in provider, connector and slug; that dispatch tries the second channel after the first fails is not built, as the scenario says (future booking-lifecycle integration)

### Requirement: REQ-SMS-018: Provider API error handling

The system SHALL satisfy this requirement: Provider API error handling.

#### Scenario: Handle provider unavailability gracefully

**GIVEN** a channel configured with MessageBird and the provider API is
unreachable,
**WHEN** SMS dispatch is triggered,
**THEN** OR's notification engine catches API error, retries per
`retryCount` setting, and logs failure. Operator sees error status in
dispatch history; channel remains active for future sends.
@e2e exclude partly covered by tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testAnUnreachableProviderYieldsAFailedResultAndLeavesTheChannelActive (phpunit): an unreachable provider comes back as a failed result with its reason and the channel stays active; the retry per `retryCount` is not exercised (see the retry scenario) and the dispatch history screen is not asserted

@e2e exclude a provider-error rule of the reminder job with no screen of its own; proven by tests/Unit/Service/Sms/SmsReminderRunnerTest.php (testAProviderThatThrowsFailsEachReminderAndTheRunGoesOn, testAFailedReminderIsTriedAgainAndRecordedSent, testAFailedReminderWithNoRetriesLeftIsNotTriedAgain) (phpunit)

### Requirement: REQ-SMS-019: SMS cost logging for billing integration

The system SHALL satisfy this requirement: SMS cost logging for billing integration.

#### Scenario: Log SMS send cost for future billing

**GIVEN** a channel dispatches SMS via provider,
**WHEN** SMS send succeeds,
**THEN** the system logs: timestamp, provider, phone number (masked),
message length (single SMS or multi-part), cost (if available from
provider). Log available for future billing integration (T3).

@e2e exclude covered by tests/Unit/Service/Sms/LogSmsProviderAdapterTest.php::testSendLogsMaskedAndReturnsPending (phpunit)

### Requirement: REQ-SMS-020: Permissions and access control

The system SHALL satisfy this requirement: Permissions and access control.

#### Scenario: Restrict channel management to authorized operators
@e2e exclude partly covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testDeclarativeCalculationsNotificationsAndRbac (phpunit), which asserts the channel administrator group holds create, read, update and delete; the five booking:sms-channel permission slugs the scenario lists are not declared, and the denied message is not asserted

**GIVEN** an operator accessing SMS Reminder Channels admin,
**WHEN** the operator attempts channel CRUD operations,
**THEN** permission checks apply:
- `booking:sms-channel:list` — view all channels
- `booking:sms-channel:create` — create new channels
- `booking:sms-channel:edit` — edit active channels
- `booking:sms-channel:activate` — activate/deactivate channels
- `booking:sms-channel:delete` — archive channels

Unauthorized users see permission denied message.

### Requirement: A reminder SMS goes to the configured provider at its send time (REQ-SMS-021)

A scheduled job SHALL hand each due SMS reminder to the provider configured on the channel. With no provider configured the channel SHALL show that it is not connected instead of reporting a send.

#### Scenario: A reminder SMS is handed to the provider
@e2e exclude a background job with no screen of its own; covered by tests/Unit/Service/Sms/SmsReminderRunnerTest.php::testADueReminderIsHandedToTheProviderAndRecorded (phpunit): the job picks the confirmed appointment whose start falls in the channel's window, the provider receives the E.164 number, the rendered body and the sender id, and the appointment records the status, time and provider reference of the send; the dispatch details are in tests/Unit/Service/Sms/SmsReminderDispatcherTest.php::testHappyPathDispatches

- **GIVEN** an SMS channel with a configured provider and an appointment whose reminder is due
- **WHEN** the job runs
- **THEN** the provider receives the message and the appointment records the send
