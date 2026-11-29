# Delta: app-administration

## ADDED Requirements

### Requirement: The admin page is one shell with tabs

The shillinq admin page MUST be one `CnAdminSettingsShell` with the board look and an underline tab strip: General (with the version card), Required fields, Own records, Connections, Appointments, Exchange rates and Corporate tax. Only the open tab MUST be mounted, and the open tab MUST be the address fragment (`#<id>`). Shillinq MUST NOT have a settings page inside the app (ADR-079): the days before a tax deadline on which a reminder goes out MUST be set on the Corporate tax tab, stored as an app setting, and used by the reminder run; empty MUST mean 7 and 1 days before.

#### Scenario: A fragment opens its tab
@e2e tests/e2e/bookkeeping-vpb-quarterly-report.spec.ts
- GIVEN an administrator
- WHEN they open /settings/admin/shillinq#vpb
- THEN the Corporate tax tab MUST be open with the Deadline reminders section
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: The reminder days take effect
@e2e exclude The reminder run is a background job; asserted in tests/Unit/Service/TaxNotificationServiceTest.php and SettingsServiceTest.php.
- GIVEN an administrator saves "14, 3" as the reminder days
- WHEN the reminder run sees a deadline 14 days away
- THEN a reminder MUST go out, and none MUST go out 7 days before

#### Scenario: Days that are not days are refused
@e2e exclude Asserted in tests/Unit/Service/SettingsServiceTest.php and ReminderDaysTest.php.
- GIVEN the reminder days "7,next week"
- WHEN an administrator saves them
- THEN the save MUST be refused and nothing MUST be stored
