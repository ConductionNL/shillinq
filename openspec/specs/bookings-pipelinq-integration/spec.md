---
status: done
---

# Spec: bookings-pipelinq-integration

**Status:** done
**Scope:** shillinq
**OpenSpec changes** (eleven slices, all archived 2026-06-14):
- [bookings-pipelinq-customer-bridge-01-config-contact-link](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-01-config-contact-link/)
- [-02-http-adapter-core](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-02-http-adapter-core/), [-03-contact-read](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-03-contact-read/), [-04-klantbeeld-read](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-04-klantbeeld-read/), [-05-detail-controller-inject](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-05-detail-controller-inject/), [-06-profile-card-ui](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-06-profile-card-ui/)
- [-07-timeline-publish-core](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-07-timeline-publish-core/), [-08-lifecycle-events](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-08-lifecycle-events/), [-09-async-retry](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-09-async-retry/), [-10-integration-e2e-tests](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-10-integration-e2e-tests/), [-11-docs-observability](../../changes/archive/2026-06-14-bookings-pipelinq-customer-bridge-11-docs-observability/)

## Purpose

The customer bridge between shillinq bookings and pipelinq: a booking can
link to a pipelinq Contact, the booking detail shows that customer's
profile and recent klantbeeld history, and booking lifecycle events are
published to the customer's pipelinq timeline. Pipelinq is never on the
critical path: every read degrades and every publish falls back to an
async retry. Written from the code on main (`lib/Service/Pipelinq/`,
`lib/Listener/Booking*Timeline*`, `lib/BackgroundJob/PipelinqTimelineRetryJob.php`,
`lib/Controller/{PipelinqSettings,BookingDetail,TimelineDeadLetter}Controller.php`,
`src/components/pipelinq/`).

## Requirements

### Requirement: The system SHALL store the pipelinq connection configuration securely

The pipelinq API endpoint MUST be stored in app config
(`pipelinq_api_endpoint`) and the API token in Nextcloud's credentials
store (`pipelinq_api_token`), never in app config. `GET
/api/pipelinq/settings` MUST return the endpoint and a `hasToken` flag,
never the token itself.

#### Scenario: The token never comes back
@e2e exclude covered by tests/Unit/Controller/PipelinqSettingsControllerTest.php::testIndexReturnsEndpointAndHasTokenFlagOnly (phpunit), which reads the settings and asserts the endpoint and `hasToken` with no `token` key and no call to read the token

- GIVEN an admin saved an endpoint and a token
- WHEN the settings are read
- THEN the response carries the endpoint and `hasToken: true` and no token value

### Requirement: The system SHALL provide an admin settings interface for the pipelinq connection

The admin settings MUST show a "Pipelinq integration" section bound to
`/api/pipelinq/settings`. Saving (`POST`) MUST keep the stored token when
no token is sent and clear it when an empty token is sent. "Test
connection" (`POST /api/pipelinq/settings/test`) MUST call the endpoint's
`/health` with a 5 second timeout and report success on a 2xx, or the
HTTP status and a sanitised message without the token otherwise. All
three endpoints MUST require the shillinq admin setting.

#### Scenario: Testing an unreachable pipelinq
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqConfigTest.php::testTestConnectionFailureOn5xx (phpunit), which answers /health with 503 and asserts success false, status 503 and the message "Pipelinq returned HTTP 503."

- GIVEN an endpoint whose `/health` answers 503
- WHEN the admin presses Test connection
- THEN the outcome reports failure with "Pipelinq returned HTTP 503."

### Requirement: The booking record SHALL carry an optional pipelinqContactId link

The `Appointment` schema MUST carry a nullable string `pipelinqContactId`:
the pipelinq Contact externalId of the booking's customer. A booking
without it is not linked and nothing is read from or published to
pipelinq for it.

#### Scenario: An unlinked booking stays local
@e2e exclude covered for the create step by tests/Unit/Listener/BookingCreatedTimelinePublishListenerTest.php::testMissingPipelinqContactIdSkipsPublish (phpunit), which asserts no publish and nothing queued; the confirm step has no test for an unlinked booking

- GIVEN an appointment without `pipelinqContactId`
- WHEN it is created and confirmed
- THEN no request goes to pipelinq

### Requirement: The adapter SHALL provide a resilient HTTP transport with bounded retries

`PipelinqContactAdapter` MUST send every request with a 3 second timeout
and the token only as `Authorization: Bearer`, never in the URL, payload
or logs. Transport errors and the statuses 408, 429 and 5xx MUST be
retried with 1s, 2s and 4s backoff, at most 3 attempts (`RetryPolicy`);
other statuses MUST NOT be retried.

#### Scenario: A transient 503 is retried
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqContactAdapterTest.php::testRetryLogicSucceedsOnSecondAttempt (phpunit)

- GIVEN pipelinq answers 503 then 200
- WHEN the adapter makes the request
- THEN it retries once after 1 second and returns the 200 body

### Requirement: The adapter SHALL fail fast via a circuit breaker

The adapter MUST share one `CircuitBreaker`: after 5 consecutive failures
it opens and requests fail without calling pipelinq; after a 300 second
cooldown it goes half-open and lets one request through; a success closes
it. Every state change MUST be logged at WARNING.

#### Scenario: The breaker opens after five failures
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqContactAdapterTest.php::testCircuitBreakerOpensAfterFiveConsecutiveFailures (phpunit)

- GIVEN five consecutive failed requests
- WHEN a sixth request is made within five minutes
- THEN it fails at once without reaching pipelinq

### Requirement: The adapter SHALL load a pipelinq Contact by externalId

`getContact(externalId)` MUST refuse an empty id and otherwise read `GET
/api/v1/contacts/{externalId}`. A 404 or malformed body MUST return a
fallback contact (and be cached) rather than an error.

#### Scenario: An unknown contact
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqContactReadTest.php::testNotFoundReturnsFallbackAndIsCached (phpunit)

- GIVEN pipelinq answers 404 for `KVK-123`
- WHEN the contact is loaded
- THEN a fallback contact is returned and no error is logged

### Requirement: The adapter SHALL cache Contact data with a bounded TTL

Contacts MUST be cached for 300 seconds under `pipelinq:contact:{externalId}`;
a cache hit MUST NOT call pipelinq. When pipelinq is unavailable (retries
exhausted or breaker open) a still-valid cached contact MUST be served.

#### Scenario: A second read within five minutes

- GIVEN a contact read one minute ago
- WHEN it is read again
- THEN the cached contact is returned without a request

@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqContactReadTest.php::testSecondLookupServesCachedContactWithoutHttpCall (phpunit)

### Requirement: The adapter SHALL load klantbeeld transaction history with pagination

`fetchKlantbeeld(externalId, limit = 5, offset = 0)` MUST read `GET
/api/v1/contacts/{externalId}/klantbeeld?limit=&offset=`, with `limit`
clamped to 1..100 and `offset` to 0 or more. History pages are not cached
across requests.

#### Scenario: The detail asks for the five latest
@e2e exclude covered in part by tests/Unit/Service/Pipelinq/KlantbeeldPageQueryTest.php::testDefaultsAndPath (phpunit: the default klantbeeld query asks for limit 5 from offset 0). Not covered: the newest-first ordering of twelve transactions, which pipelinq decides


- GIVEN a linked contact with twelve transactions
- WHEN the klantbeeld is read with the defaults
- THEN the five newest transactions come back

### Requirement: The adapter SHALL handle empty or unavailable klantbeeld gracefully

`fetchKlantbeeld` MUST never throw: a 404 MUST give an empty available
page, and exhausted retries, an open breaker or a malformed body MUST give
an `unavailable` result with a WARNING log.

#### Scenario: Pipelinq is down
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqKlantbeeldTest.php::testKlantbeeldUnavailableWhenEveryAttemptAnswers500 (phpunit)

- GIVEN pipelinq answers 500 on every attempt
- WHEN the klantbeeld is read
- THEN an unavailable result is returned and the caller keeps working

### Requirement: The booking detail controller SHALL inject customer profile and history when a contact is linked

`GET /api/v1/bookings/{id}` MUST return the appointment and, when
`pipelinqContactId` is set, its pipelinq contact profile and recent
klantbeeld transactions; for an unlinked appointment it MUST return
`notLinkedToPipelinq: true`. It MUST answer 400 for an empty id, 404 for
an unknown or inaccessible appointment and 503 when OpenRegister is
unavailable.

#### Scenario: A linked booking
@e2e exclude covered by tests/Unit/Controller/BookingDetailControllerTest.php::testLinkedBookingHydratesProfileAndHistory (phpunit)

- GIVEN an appointment linked to contact `KVK-123`
- WHEN its detail is requested
- THEN the response carries the appointment, the contact profile and the history

### Requirement: The booking detail SHALL render even when pipelinq fails

When the adapter fails, the endpoint MUST still answer 200 with the
appointment and a `contactError`, so the booking detail renders.

#### Scenario: Pipelinq errors on the profile
@e2e exclude covered in part by tests/Unit/Controller/BookingDetailControllerTest.php::testAdapterFailureDegradesGracefully (phpunit: the appointment is returned with 200, `contactError` says pipelinq is temporarily unavailable without the upstream status or path, and the contact is null)


- GIVEN the contact read fails
- WHEN the booking detail is requested
- THEN the appointment is returned with `contactError` set

### Requirement: The detail view SHALL render a read-only customer profile card

The appointment detail (`AfspraakDetail.vue`) MUST show
`PipelinqProfileCard` with the linked contact's details, read-only, and a
"not linked" hint when the booking has no contact.

#### Scenario: Not linked
@e2e exclude covered in part by tests/Unit/Controller/BookingDetailControllerTest.php::testUnlinkedBookingSetsNotLinkedFlag (phpunit: an unlinked appointment answers `notLinkedToPipelinq` true with no contact and no klantbeeld). Not covered: the card text


- GIVEN an unlinked appointment
- WHEN its detail opens
- THEN the card says the booking is not linked to pipelinq

### Requirement: The detail view SHALL render the transaction-history section with fallbacks

The detail MUST show `KlantbeeldTimeline` with the recent transactions,
and distinct empty, unavailable and hidden states.

#### Scenario: History unavailable
@e2e exclude covered in part by tests/Unit/Controller/BookingDetailControllerTest.php::testKlantbeeldUnavailableKeepsProfile (phpunit: the profile stays when the klantbeeld is unavailable). Not covered: the history section's unavailable state in the page


- GIVEN the klantbeeld result is unavailable
- WHEN the detail renders
- THEN the history section shows its unavailable state and the rest of the page works

### Requirement: The adapter SHALL publish a timeline event to pipelinq

`publishWithOutcome(event)` MUST `POST /api/v1/timeline` with `type`,
`externalId`, `timestamp`, `contactId` and `metadata`, through the same
retry and breaker, and MUST return an outcome instead of throwing.

#### Scenario: A publish succeeds
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqTimelineAuthHandlingTest.php::testSuccessOutcomeOn201 (phpunit)

- GIVEN pipelinq accepts the event
- WHEN it is published
- THEN the outcome is success and an INFO line is logged

### Requirement: The system SHALL publish a booking-created timeline event on persist

`BookingCreatedTimelinePublishListener` MUST listen to OpenRegister's
object-created event for `Appointment` and, when the booking has a
`pipelinqContactId`, publish `booking.created`; a failed publish MUST be
handed to the retry queue and MUST NOT block or fail the booking.

#### Scenario: Pipelinq is down at booking time
@e2e exclude covered by tests/Unit/Listener/BookingCreatedTimelinePublishListenerTest.php::testFailureHandsOffToRetryQueue (phpunit), which fails the publish for a linked booking and asserts the event is queued for retry; that the booking itself is saved is OpenRegister's write, not asserted here

- GIVEN pipelinq is unreachable
- WHEN a linked booking is created
- THEN the booking is saved and the event is queued for retry

### Requirement: The system SHALL publish confirmed, cancelled, and completed timeline events

`BookingLifecycleTransitionListener` MUST publish `booking.confirmed`,
`booking.cancelled` (with the cancellation reason in the metadata when
present) and `booking.completed` when a linked appointment transitions to
those states, with the same fail-soft handling.

#### Scenario: A cancellation with a reason
@e2e exclude covered by tests/Unit/Listener/BookingLifecycleTransitionListenerTest.php::testCancelledTransitionForwardsCancellationReason (phpunit)

- GIVEN a linked appointment
- WHEN it is cancelled with reason "Customer ill"
- THEN `booking.cancelled` is published with that reason in its metadata

### Requirement: The system SHALL treat timeline auth failures as permanent

A 401 on a timeline publish MUST be logged at ERROR as "Invalid pipelinq
API token" (without the token), MUST alert the admin through the
pipelinq admin notifier and MUST NOT be queued for retry.

#### Scenario: A revoked token
@e2e exclude covered by tests/Unit/Listener/BookingLifecycleTransitionListenerTest.php::testAuthRejectedOutcomeFiresAdminNotifierAndSkipsRetry (phpunit)

- GIVEN pipelinq answers 401
- WHEN a lifecycle event is published
- THEN the admin is alerted and nothing is queued

### Requirement: The system SHALL retry failed timeline events via a background job

A transient publish failure MUST be stored as a `TimelinePublishRetryEntry`
(event fields, `retryCount`, `maxRetries` default 3, `nextRetryAt`,
`lastError`, `lastAttemptAt`) and retried by `PipelinqTimelineRetryJob`
after 1, 5 and 30 minutes; a tick that runs before `nextRetryAt`
reschedules itself; a successful retry deletes the entry.

#### Scenario: The second try succeeds
@e2e exclude covered by tests/Unit/BackgroundJob/PipelinqTimelineRetryJobTest.php::testSuccessfulRetryDrainsEntry (phpunit)

- GIVEN a queued `booking.created` event
- WHEN the job runs after a minute and pipelinq accepts it
- THEN the retry entry is deleted

### Requirement: The system SHALL dead-letter exhausted timeline events

An event that still fails after its last retry MUST move to
`TimelineDeadLetter` (with `failedAt` and `lastError`) and be logged at
ERROR with the booking id and event type. Admins MUST be able to list
dead letters (`GET /api/pipelinq/dead-letter`) and re-queue one (`POST
/api/pipelinq/dead-letter/{id}/retry`), which writes a fresh retry entry
with `retryCount` 0 and stamps `dispatchedAt` on the dead letter.

#### Scenario: An admin re-queues a dead letter
@e2e exclude covered by tests/Unit/Controller/TimelineDeadLetterControllerTest.php::testRetryRequeuesAndStampsDispatchedAt (phpunit): retrying a dead letter saves a new retry entry, schedules its retry job and stamps dispatchedAt on the dead-letter row

- GIVEN a dead-lettered `booking.confirmed` event
- WHEN the admin retries it
- THEN a new retry entry is queued and the dead letter shows `dispatchedAt`

### Requirement: The integration SHALL emit structured logs across success and failure paths

Requests, publishes, breaker transitions, retries and dead letters MUST
be logged with context and never with the token.
`CustomerBridgeMetricsService` MUST count contact reads (fresh, cached,
fallback, stale served), timeline publishes (succeeded, deferred,
permanently failed), retry attempts and dead letters, and record the
circuit state.

#### Scenario: A failure is traceable without the token
@e2e exclude covered by tests/Unit/Service/Pipelinq/PipelinqTimelinePublishTest.php::testAFailedPublishIsLoggedAndNoLineHoldsTheToken (phpunit): a publish that fails on every attempt leaves warning lines, and no line holds the bearer token

- GIVEN a failed publish
- WHEN the logs are read
- THEN the failure is logged and the line holds no token

### Requirement: The integration SHALL provide admin and developer documentation

`docs/Integrations/pipelinq-admin.md` MUST describe configuring and
troubleshooting the connection, and `docs/Integrations/pipelinq-architecture.md`
the adapter, retry, breaker and timeline design.

#### Scenario: An admin sets up the bridge

- GIVEN a new installation
- WHEN the admin follows pipelinq-admin.md
- THEN the connection is configured and tested from the admin settings

### Requirement: The customer bridge SHALL be covered by unit tests and an admin-panel browser test

Unit tests MUST cover the breaker, retry queues, admin notifier,
klantbeeld result and metrics (`tests/Unit/Service/Pipelinq/`) and the
`pipelinqContactId` register fragment. `tests/e2e/pipelinq-customer-bridge.spec.ts`
MUST cover the admin configuration panel: it mounts with endpoint, token
and action buttons, accepts an endpoint and token, offers Test
connection, and keeps the endpoint across a reload.
`tests/Integration/Pipelinq/PipelinqMockServer.php` and its fixtures
stand in for pipelinq; an integration or browser run of a booking's full
lifecycle against it is not built yet.

#### Scenario: The endpoint survives a reload

- GIVEN an admin saved a pipelinq endpoint
- WHEN the settings page is reloaded
- THEN the endpoint field still shows it
