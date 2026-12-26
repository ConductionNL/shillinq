## MODIFIED Requirements

### Requirement: The SMS reminder is dispatched through the connector, not OpenRegister's channels

The SMS reminder rule SHALL be declared under `x-shillinq-sms-dispatch` and SHALL NOT name `sms` under `x-openregister-notifications`.

#### Scenario: The SMS reminder is declared where Shillinq sends it
@e2e exclude covered by tests/Unit/Service/BookingSmsReminderChannelFragmentTest.php::testDeclarativeCalculationsNotificationsAndRbac (phpunit)

- GIVEN `BookingSmsReminderChannel`
- WHEN its declarations are read
- THEN `onBookingReminderDue` is under `x-shillinq-sms-dispatch` and `x-openregister-notifications` is absent

#### Scenario: The guard has no exceptions left
@e2e exclude covered by tests/Unit/Settings/NotificationChannelsTest.php (phpunit)

- GIVEN `NotificationChannelsTest`
- WHEN the three rules are fixed
- THEN `KNOWN_EXCEPTIONS` is empty and the test passes
