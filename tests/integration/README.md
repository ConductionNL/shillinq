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

These two collections call every route in `appinfo/routes.php` (all 377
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

None left. The two routes this list held, `/api/v1/transactions` and
`/api/v1/documents`, read the schemas `Transaction` and `Document`, which the
`shillinq` register does not carry. Since `wbso-lists-read-the-ledger` their
list and show read `GLTransaction` and the financial documents; their write
routes (`POST`, `.../post`, `.../reverse`, `.../file`, `.../archive`) are
gone, so the write-guards collection no longer calls them.

The other 28 routes of the first list (measured 7 Dec 2026) answer 404/403 now;
their calls are in the `madeUpIdAnswers` folder of both collections.

`VAT_Filings.postman_collection.json` runs without integriq, as CI does: `POST
/api/vat-returns/{id}/submit` answers 503 `sbr-filing-not-configured`, naming
the missing Digipoort connection, and the return stays draft (it answered a
generic 409 before, and the collection expected a filed return). The
submitted-state checks (second submit 409, delete of a submitted return 409)
need integriq's Digipoort connector and are not in this collection. Its
requests authenticate with an app password issued in setup, so the 300 ms
request budget measures the API, not the login hash.
