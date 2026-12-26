# Tasks: portal-client-strip-cards

- [x] 1. `CLIENT_STRIP_CARDS_COLLECTION` in `PortalContributionConstants`, added for audience `client` in `PortalContributionProvider::getContribution()`.
- [x] 2. Dutch labels in `l10n/source/nl.json` and `en.json`, then `npm run l10n:build`.
- [x] 3. PHPUnit `testTheClientManifestReadsItsOwnStripCards`.
- [x] 4. Bookings per card (drawdowns): moved to its own change; nothing of it is in this one.
- [x] 5. "Uren over" reads the pool's `remainingHours` (purchased minus the materialized drawdowns, prepaid-hour-bundles REQ-RETN-014) instead of `openingBalanceHours`, which is the import's snapshot and never moves; `lowBalance` is in the row too. PHPUnit `testTheClientManifestReadsItsOwnStripCards`.
