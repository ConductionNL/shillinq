# Change: prepaid-hour-bundles

## Why

A strippenkaart is prepaid credit: a client buys a bundle of hours up front, the hours worked for them draw it down, and when the balance runs low they buy the next bundle. Conduction kept these cards in Jira/Tempo (a Tempo account per card, a Budget issue per bundle, worklogs as consumption) and they move into shillinq (Ruben, 20 Dec 2026). Shillinq holds the purchased hours and the balance, humaniq hours draw it down, pipelinq shows it on the client.

Shillinq already has the mechanism: `RetainerPool` with `RetainerDrawdown` per time entry and a `drawnHours` aggregation (capability `retainer-billing-management`). What it lacks is the prepaid shape. A retainer pool is a monthly allocation with a required end date, an amount, a rate, rollover and a period-end true-up. A strippenkaart has none of those: it has purchased hours, the bundles they came from, no end date until it is used up, often no known price, and it needs a signal when it runs low.

## What changes

- `RetainerPool.poolKind`: `periodic` (default, today's behaviour unchanged) or `prepaid`.
- New `RetainerPool` fields for a prepaid pool: `purchasedHours`, `bundles[]` (reference, hours, price, date, validUntil), `openingBalanceHours`, `lowBalanceThresholdHours`, `externalReference`.
- `periodEnd`, `poolAmount` and `retainerRate` on `RetainerPool`, and `drawdownRate` and `drawdownAmount` on `RetainerDrawdown`, are no longer required by the schema: a prepaid pool in hours has no end date and may have no price. A periodic pool still needs them by REQ-RETN-001.
- RetainerPool and RetainerDrawdown move to 0.2.0; the app version moves so an instance re-imports them.
- The remaining balance of a prepaid pool and its low-balance signal (REQ-RETN-013, REQ-RETN-014).

Generic: nothing names Jira, Tempo or a client. The Jira import (`jira-migration` `importer/pipelines/strippenkaart.py`) fills these fields; any other source can.

## Out of scope

- A pipelinq client view of the balance: pipelinq reads the pool by `clientId` in its own change.
- Selling a bundle from a sales order: a later change, once bundles carry prices from the order flow.

## Impact

- Register: `lib/Settings/register.d/prepaid-hour-bundles.json` (new), `retainer-billing-engine.json` (required lists, versions).
- No data migration: every existing pool is `periodic` by default and keeps every field it has.
