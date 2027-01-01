# Declarative pages, group 1: transactions

## Why

Every page becomes manifest config over shared widgets (Ruben, 29 Dec 2026). This change converts `WbsoTransactions`, one of the five pages in ConductionNL/shillinq#5019. It waited on a date range for an endpoint index, which nextcloud-vue#3910 added.

## What changes

- `WbsoTransactions` on `/bookkeeping/transactions` is a `type: "index"` page over `GET /api/v1/transactions` (`entitySource: "endpoint"`, `rowsPath: "transactions"`).
- The status filter becomes the quick filters All, Draft, Posted and Reversed, sent as `status`.
- The type filter becomes a filter strip on `transactionType`, sent as `type`.
- The From and To dates become a date-range sidebar field on `transactionDate`, sent as `dateFrom` and `dateTo`.
- The columns stay the same; the amount is shown as euros with the shared currency formatter.
- The Create Transaction button is dropped. It only showed when the endpoint answered `canCreate: true`, which it never does, and its click emitted an event nothing handled.
- The hand-written `TransactionsView.vue` and its specs are deleted.
