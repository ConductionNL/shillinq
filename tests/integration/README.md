# Integration Tests (Newman / Postman)

This directory contains Newman/Postman test collections for API integration testing.

## Enabling in CI

In `.github/workflows/code-quality.yml`, set:

```yaml
enable-newman: true
```

## Running locally

```bash
npm install -g newman
newman run tests/integration/shillinq.postman_collection.json \
  --env-var base_url=http://nextcloud.local \
  --env-var admin_user=admin \
  --env-var admin_password=admin
```

The variable names (`base_url`, `admin_user`, `admin_password`) match what the CI workflow passes.
In CI the server runs on `http://localhost:8080` (PHP built-in server); locally use `http://nextcloud.local`.

## Structure

Add your Postman collection JSON files to this directory. The CI runner picks up
all `*.postman_collection.json` files automatically.

## shillinq-api-read and shillinq-api-write-guards (route reach)

These two collections call every route in `appinfo/routes.php` (376 of the 377
distinct `/api` routes reached, measured 7 Dec 2026; routes.php has 381 entries
because four routes are declared twice: `GET`/`PATCH /api/bookings/{id}/notification-triggers`,
`GET /api/admin/notification-monitor`, `POST /api/admin/notification-monitor/disable-all` on a clean NC34 + PG16 seeded by
`tests/e2e/ci-seed.sh`, which `newman-seed-command` runs in CI). `00 setup` creates
the non-admin user `newman-reach-user` and an app password per user; `99 teardown`
revokes them. Per route:

- **read (GET)**: the admin answer (status and body shape; a made-up id gives the
  404/400 error path), an anonymous call that must be refused (401/403) and return
  no data (`/api/openapi.json` and the public appointment/webhook routes assert
  their anonymous answer), and the non-admin answer (403 where admin-only).
- **write (POST, PUT, PATCH, DELETE)**: an anonymous call with an empty body that
  must be refused; a non-admin call with an empty body (403, or its 400/404/409);
  and, where the route takes an id, the admin call with a made-up id asserting the
  error path (made twice, same answer). A write without an id is never called as
  admin, and a write that would succeed is never called.

Regenerate both from a probe of a live instance rather than editing them by hand.

### Bugs found: 500 for a made-up id (left out until fixed)

Each should answer 404 (or 403 for a caller without access). The calls that
answer 500 are left out; the other callers of the same route are asserted.

| Route | 500 for |
|---|---|
| `GET /api/administrations/{id}/export` | admin, non-admin AND anonymous (the anonymous call is not refused, so this route has no assertion at all) |
| `GET/PUT/DELETE /api/vat-returns/{returnId}`, `GET .../checks`, `POST .../submit`, `.../rebase`, `.../detect-drift` | admin, non-admin |
| `POST /api/vat-corrections/{correctionId}/prepare`, `.../file`, `GET .../supplementary-return` | admin, non-admin |
| `POST /api/fiscal-years/{fiscalYearId}/vat-corrections/check` | admin, non-admin |
| `POST /api/aansluitingen/results/{resultId}/resolve`, `.../reopen` | admin, non-admin |
| `POST /api/v1/payment-runs/{id}/export`, `.../reconcile`, `.../submit` | admin, non-admin |
| `GET/PATCH /api/bookings/{id}/notification-triggers` | non-admin |
| `GET /api/relations/{customerId}/both-sides`, `DELETE /api/relations/links/{customerId}` | admin |
| `GET /api/v1/invoices/{invoiceId}`, `.../pdf`, `POST .../post` | admin |
| `GET /api/v1/accounts/hierarchy`, `GET /api/v1/accounts/{accountNumber}` | admin |
| `GET /api/v1/transactions`, `GET .../{id}`, `POST .../{id}/post`, `.../reverse` | admin |
| `GET /api/v1/documents`, `GET .../{id}`, `POST .../{id}/file`, `.../archive` | admin |
| `GET /api/v1/budget-line-commitments`, `GET /api/v1/segment-results` | admin |

Also: `VAT_Filings.postman_collection.json` is red on such an instance: `POST
/api/vat-returns/{id}/submit` answers 500 ("Property 'taxonomyVersion' should be
type 'string' but is 'null'"), so the submitted-state assertions after it fail too.
