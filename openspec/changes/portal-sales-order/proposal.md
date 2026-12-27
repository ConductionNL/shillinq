# Proposal: portal sales order

## Why

Portaliq's client-plan-order change (REQ-CPO-003, REQ-CPO-004, REQ-CPO-005) lets a client administrator
order more storage, licences or options from the portal. Its order page needs a place to write the
order. Ruben decided on 27 Dec 2026 (shillinq#4220): a portal order is saved as a requested
SalesOrder that a person confirms, priced from shillinq's own products and price lists (the
catalogue owner was decided on 26 Dec on portaliq#5101).

## What changes

- A portal endpoint `POST /api/portal/orders` takes portaliq's forward of the client audience. It
  finds the client's CustomerMaster by its `externalReference` (the assertion's client id). It
  prices each line from shillinq's catalogue (`CatalogueProduct`, package-catalogue-plans, shillinq#4428), never from the request, and saves
  one SalesOrder in the new state `requested` with its lines and the purchase number.
- The SalesOrder lifecycle (bookkeeping-quote-order-invoice) gains the state `requested` and two
  transitions: `confirmRequest` (requested to confirmed, behind the same credit check as `confirm`)
  and `declineRequest` (requested to cancelled).
- The portal contribution offers the endpoint as the endpoint-forward action `create-order`, and a
  collection of the client's own sales orders for the order page.

## Depends on

- shillinq#4428 (package catalogue served to the portal as plans, PR #4435): the order lines are priced
  from its `CatalogueProduct`. Tasks 3 to 5 start when it has merged.

## Out of scope

- The approval limit and the second administrator (REQ-CPO-004) stay in portaliq; shillinq only
  stores what portaliq forwards once it is placed.
- The ticket for the operator (REQ-CPO-003, second scenario) is pipelinq's.

## Impact

- `lib/Settings/register.d/bookkeeping-quote-order-invoice.json` (lifecycle), a new fragment for
  the order origin and purchase number, `appinfo/routes.php`, a controller and a service under
  `lib/`, the portal contribution constants, unit tests for each.
