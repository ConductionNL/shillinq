# Declarative pages, group 1

## Why

Every page becomes manifest config over shared widgets (Ruben, 29 Dec 2026). This change converts `AfspraakDetail`, the first of the five pages in ConductionNL/shillinq#5019. The other four wait on library gaps: a date range on an endpoint index (nextcloud-vue#3910) and a tree view over an endpoint (nextcloud-vue#3914).

## What changes

- `AfspraakDetail` is a `type: "detail"` page that reads `/api/v1/bookings/{id}` (`entitySource: "endpoint"`, `recordPath: "booking"`), with a facts card for the booking fields and two registered body widgets: the Pipelinq profile and the paged transaction history.
- The hand-written `AfspraakDetail.vue` page is deleted; its profile card and history timeline stay as the components the two widgets mount.
- The history widget keeps Load more, reading the next page from the same endpoint with `limit` and `offset`.
