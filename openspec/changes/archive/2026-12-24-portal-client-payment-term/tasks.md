# Tasks: portal-client-payment-term

- [x] 1. `CLIENT_BILLING_COLLECTION` in PortalContributionConstants, added to the `client` audience in `getContribution()` after its pages (PortalContributionProvider).
- [x] 2. PHPUnit: the client's `myBilling` scope, claim, field and Dutch words; the client manifest's collection list.
- [x] 3. l10n: `{value} days` in `l10n/source/en.json` and `nl.json`, rebuilt.
- [x] 4. portaliq `mijn-conduction` site: show the term from `myBilling` instead of "30 dagen" (portaliq change; on portaliq main: `shillinq:salesInvoices` filledLede "Betaaltermijn {paymentTermDays} dagen" with a `myBilling` row).
- [x] 5. The client's `myBilling` also carries `deliveryMethod` (Factuur, the same Dutch words as the customer's) and `invoiceEmail` (Factuur-e-mailadres), for board conduction/PtInvoices; existing catalogue keys, no new l10n.
