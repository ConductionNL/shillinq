# Tasks: admin-settings-tabs

- [x] 1.1 Shell props `tabsVariant="underline"`, `lazyTabs`, `tabInFragment`; version card on General; tab from the fragment; nextcloud-vue `^2.259.0`
- [x] 1.2 Tab `vpb` Corporate tax with the reminder days field; `VpbSettings` page and menu entry removed (ADR-079)
- [x] 1.3 `vpb_reminder_days` stored by `SettingsService` (normalised by `ReminderDays`) and read by `TaxNotificationService`
- [x] 1.4 Tests: `ReminderDaysTest`, `SettingsServiceTest::testTheReminderDaysAreStoredLargestFirstOrRefused`, `TaxNotificationServiceTest::testReminderWindowFollowsTheDaysSetOnTheAdminPage`, vitest `adminSettingsTabs`, `adminRootCoverage`, `settingsViewsRender`
- [x] 1.5 e2e `bookkeeping-vpb-quarterly-report.spec.ts` opens `#vpb` on the admin page: written, runs in nightly
