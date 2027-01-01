# Declarative pages, group 1: WBSO transactions and documents

## Why

Every page becomes manifest config over shared widgets (Ruben, 29 Dec 2026). This change converts `WbsoTransactions` and `WbsoDocuments`, two of the five pages in ConductionNL/shillinq#5019. Both waited on a date range for an endpoint index, which nextcloud-vue#3910 added.

## What changes

- `WbsoTransactions` on `/bookkeeping/transactions` is a `type: "index"` page over `GET /api/v1/transactions`; `WbsoDocuments` on `/bookkeeping/documents` one over `GET /api/v1/documents` (`entitySource: "endpoint"`).
- The status filter becomes quick filters (All, Draft, Posted, Reversed; All, Draft, Filed, Archived), sent as `status`.
- The type filter becomes a filter strip, sent as `type`.
- The transaction From and To dates become a date-range field sent as `dateFrom` and `dateTo`; the document Filed from date a one-bound date sent as `filedFrom`.
- The columns stay the same. Status and document type show their translated label (`enumLabels`), the amount is shown as euros, and the file reference is a link.
- The Create Transaction and Upload Document buttons are dropped. They only showed when the endpoint answered `canCreate: true`, which it never does, and their clicks emitted events nothing handled.
- The hand-written `TransactionsView.vue` and `DocumentsView.vue` and their specs are deleted.
