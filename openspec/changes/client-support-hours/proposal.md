# A client portal reads its monthly support bundle

## Why

The client portals' overview shows a support bundle the way the board conduction/PtHomeMkb draws it: "Supporturen in december 3 van 8 gebruikt", and the day unused hours lapse (portaliq `client-support-contract`, REQ-CSP-009, design question Q4). shillinq records hours against a client in `RetainerPool`, but the portal can only read prepaid pools (`myStripCards`), and a periodic pool has no hours used or hours left.

## What changes

- `RetainerPool` gains `includedHours` (the hours a periodic hour pool holds for its period) and two materialised calculations: `usedHours`, the hours of its materialized drawdowns, and `hoursLeft`, `includedHours` minus those hours.
- The client portal contribution gains a read-only, not listable collection `mySupportHours`: periodic pools that count in hours, under the same scope as `myStripCards`.

## Impact

- `lib/Settings/register.d/client-support-hours.json`, `lib/Portal/PortalContributionConstants.php`, `lib/Portal/PortalContributionProvider.php`, the `en` and `nl` catalogues.
- No change for prepaid pools: `remainingHours`, `lowBalance` and `myStripCards` stay as they are.
