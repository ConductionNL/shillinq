# Subscription contracted quota

## Why

Board commonground/PtStart measures two key figures against what the client
contracted: Gebruikers reads "8 licenties vrij" under 412 users, Opslag reads
"van 2 TB" with a "Bijna vol" chip. Portaliq can measure a figure against a
second source since portaliq#4952, but the subscription (shillinq's
`subscriptions` collection, a RecurringInvoiceProfile) only says what it bills,
not how many seats and how much storage it covers.

## What changes

- RecurringInvoiceProfile gains two optional fields, `contractedSeats` and
  `contractedStorageBytes` (fragment `register.d/subscription-contracted-quota.json`,
  schema version 0.4.0).
- The portal `subscriptions` collection exposes both, in the list and on the
  detail card.
- The conduction example set gets Noorderwaard's subscription (420 licences,
  2 TB, the same lines as its invoices), so the mijn-commonground seed can carry it.

## Not in this change

The site config of mijn-commonground (portaliq) and the seed file in
workspace-demo; both follow in their own repositories.
