# Proposal: client-subscription-limits

## Why

Board conduction/PtEnvironment draws a client's storage and users against what the subscription covers: "612 GB van 1 TB" and "212 van 250". The portal's usage widget reads those limits (`contractedStorageBytes`, `contractedSeats`) from shillinq's `subscriptions` collection. That collection is offered to the `customer` audience only, scoped on the `customerMasterId` claim, which a client-portal account does not carry. A client account therefore reads no subscription, and the limits never show, on Mijn Conduction and on Mijn commonground.nu alike.

## What changes

- The client manifest adds a `subscriptions` collection on `RecurringInvoiceProfile`, scoped by `customerMasterId` through a one-hop join on CustomerMaster: the customer whose `externalReference` equals the claim `pipelinq.clientId`. It is not listable, carries the subscription fields including the contracted seats and storage, and has no cancel action.
- The customer manifest's own `subscriptions` stays as it was.
- The conduction example set gets a subscription for Gemeente Zuiddrecht covering 250 seats and 1 TB, the figures the board draws.

## Impact

- `lib/Portal/PortalContributionConstants.php`, `lib/Portal/PortalContributionProvider.php` (siteRows).
- `lib/Settings/example-sets/conduction.json`.
- Tracks ConductionNL/shillinq#4441; found under ConductionNL/portaliq#5242.
