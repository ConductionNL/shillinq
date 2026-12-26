# Proposal: portal-client-invoices

## Why

The client portal Mijn Conduction (portaliq site mijn-conduction, board conduction/PtHome) draws a
"Facturen" figure: what the client organisation still owes. A client signs in with portaliq's
audience `client`, linked to its pipelinq client organisation by the claim `pipelinq.clientId`
(portaliq clientLink, the claim stackiq scopes its environments on). Shillinq contributes to
customer, supplier, accountant, parent, employer, citizen and business, but not to `client`, so
the figure and the invoices page stay empty for every client.

## What changes

- Shillinq contributes to the audience `client`: the invoices (`salesInvoices`) and the payment
  requests on them, read only, no action (a services client pays by bank transfer).
- The rows are scoped by a one-hop join on CustomerMaster, as the employer's are: an invoice's
  `customerId` must be a customer whose `externalReference` (the id of this customer in another
  app, billable-period-becomes-an-invoice) is the account's `pipelinq.clientId`. No new field.
- The link itself is data: an operator (or a demo seed) writes the pipelinq client id into the
  customer's `externalReference`. The conduction example set does not, because it installs without
  pipelinq and a lookup that finds nothing refuses the set.

## Out of scope

Paying online from the client portal; linking customers to clients automatically.
