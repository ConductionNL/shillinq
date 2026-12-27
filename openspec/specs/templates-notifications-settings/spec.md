---
status: done
---

# templates-notifications-settings Specification

## Purpose
Places the seven template and notification-configuration pages in the navigation and keeps each directly routable. They were once meant to move into a Settings "Templates & Notifications" section; that move was never built, so the six communication pages sit in the Communication group and the count templates in Inventory, each with its own route. The read/write posture of each page is unchanged: the NotificationMonitor is a read-only delivery view, and the template, trigger and SMS-channel pages are editable configuration.
## Requirements
### Requirement: REQ-TMPLSET-001 — The seven template and notification-config pages SHALL each be routable from the navigation group that declares them

The seven pages — `ConfirmationTemplates`, `ReminderTemplates`, `CancellationTemplates`, `CountTemplates`, `NotificationTriggers`, `NotificationMonitor`, and `SmsReminderChannels` — are declared in `bookings-email-templates.json`, `inventory-cycle-count.json`, `bookings-notification-triggers.json` and `bookings-sms-reminder-channel.json`. The six communication pages sit in the `Communicatie` group of the generated shell and `CountTemplates` in the `Inventory` group. `src/menu-layout.json` does not remove them and the Settings page has no `templates-notifications` section. Each page is an `index` page whose `route` resolves directly (deep link). The four source `manifest.d` fragments declare what each page is and where it lives.

#### Scenario: The six communication leaves sit in Communication and the count templates in Inventory

- **GIVEN** the generated shell `src/manifest.d.shell.json` and `src/menu-layout.json`
- **WHEN** the children of the `Communicatie` and `Inventory` groups are read
- **THEN** `ConfirmationTemplates`, `ReminderTemplates`, `CancellationTemplates`,
  `NotificationTriggers`, `NotificationMonitor` and `SmsReminderChannels` are
  children of `Communicatie`, `CountTemplates` is a child of `Inventory`, and
  `menu-layout.json` removes none of the seven

@e2e exclude covered by tests/vitest/templatesNotificationsLocation.spec.js (vitest): it reads the generated shell and the menu layout and asserts which group each of the seven sits in and that none is removed

#### Scenario: Every one of the seven opens by its own route

- **GIVEN** the generated shell
- **WHEN** the pages of the seven leaves are read
- **THEN** each is an `index` page with its own route under `/communication/` or
  `/inventory/`, and the Settings page declares no `templates-notifications` section

@e2e exclude covered by tests/vitest/templatesNotificationsLocation.spec.js (vitest): it asserts the page type and route of each of the seven and that the Settings sections name no `templates-notifications`

#### Scenario: The shell leaves are the ones the fragments declare

- **GIVEN** the four source fragments `src/manifest.d/bookings-email-templates.json`,
  `src/manifest.d/inventory-cycle-count.json`,
  `src/manifest.d/bookings-notification-triggers.json` and
  `src/manifest.d/bookings-sms-reminder-channel.json`
- **WHEN** each of the seven pages is looked up in its fragment and in the shell
- **THEN** the page is declared in its fragment and the shell carries the same route

@e2e exclude covered by tests/vitest/templatesNotificationsLocation.spec.js (vitest): it compares the route of each of the seven in the shell with its source fragment

### Requirement: REQ-TMPLSET-002 — The NotificationMonitor SHALL remain a read-only delivery view; the template, trigger, and SMS-channel leaves remain editable config

`NotificationMonitor` MUST remain a read-only view of notification delivery, while the remaining six leaves MUST remain editable configuration (e-mail/cancellation/count templates, notification triggers, SMS reminder channels); no posture changes.

#### Scenario: Posture of the seven pages

- **GIVEN** the seven pages opened from their navigation groups
- **WHEN** each is inspected for affordances
- **THEN** `NotificationMonitor` MUST remain read-only, and
  `ConfirmationTemplates`, `ReminderTemplates`, `CancellationTemplates`,
  `CountTemplates`, `NotificationTriggers`, and `SmsReminderChannels` MUST remain
  editable config

@e2e exclude no posture was changed, so the pages' own tests hold it; a dedicated posture test across the seven belongs with the pages themselves (drift recorded on shillinq#4223)
