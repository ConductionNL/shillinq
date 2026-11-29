# Proposal: admin-settings-tabs

## Why

ADR-004 Settings (amended 29 Nov 2026, hydra change `admin-settings-tabs`, row 5) makes every fleet admin page one `CnAdminSettingsShell` with tabs: board look, underline strip, the open tab in the address fragment, lazy tabs, the version card on the first tab. Shillinq's page had the folder strip, mounted every tab, read the tab from `?tab=` and put the version card at the end. ADR-079 allows no settings page inside the app, and the in-app Vpb settings page (`/bookkeeping/vpb/settings`) was one; its form also saved keys the server dropped, so its reminder days never took effect.

## What changes

- `src/views/settings/AdminRoot.vue`: `tabsVariant="underline"`, `lazyTabs`, `tabInFragment`; the version card back on General (`versionCardPosition` default); the open tab read from the fragment. nextcloud-vue `^2.259.0` (first release with `tabInFragment`).
- A seventh tab `vpb` Corporate tax (board ShInstellingen draws the strip) with Deadline reminders: the days before a tax deadline a reminder goes out.
- `vpb_reminder_days` is an app setting (`SettingsService::REMINDER_DAYS_KEY`, normalised by `ReminderDays`, refused when not whole days 1-366), and `TaxNotificationService` reminds on those days (default 7 and 1, as before).
- The in-app page `VpbSettings` and its menu entry are removed. Its four tax treatment fields were labels nothing stored or read; they are not carried over.
