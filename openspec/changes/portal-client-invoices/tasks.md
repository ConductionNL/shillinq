# Tasks: portal-client-invoices

- [x] 1. `client` in `getAudiences()`; `clientManifest()` with `salesInvoices` and `paymentRequests`,
  scoped through CustomerMaster `externalReference` on `pipelinq.clientId`, no actions
  (PortalContributionProvider, PortalContributionConstants::CLIENT_SCOPE_CLAIM).
- [x] 2. PHPUnit: the client manifest, its join and claim, no actions; the audience list; Dutch group
  label and pages.
- [ ] 3. workspace-demo conduction: enable shillinq and write each client's pipelinq id into its
  customer's `externalReference` in the seed, so Mijn Conduction's Facturen figure shows the open
  invoice (portaliq env-portal-match-1220, seed D).
