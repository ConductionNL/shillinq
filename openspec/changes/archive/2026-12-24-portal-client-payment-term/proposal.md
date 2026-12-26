# Proposal: portal-client-payment-term

## Why

Mijn Conduction says "Betaaltermijn 30 dagen" on its invoices page, written in the site file. Conduction's term is 14 days, and a client may have another one. The term already lives on the client's customer (`CustomerMaster.paymentTermDays`), and invoices take their due date from it, but a client-portal account (audience `client`) cannot read it: `myBilling` is only offered to the audience `customer`.

## What changes

- The client manifest gets `myBilling`: the customer whose `externalReference` is the account's `pipelinq.clientId` claim, read by that field, one non-listable row with only `paymentTermDays` ("Betaaltermijn", "{value} dagen").
- No page of its own: the site reads the row where it shows the term (portaliq's site file, in its own change).
- No register change. Conduction's 14 days is data on its customers, not a schema default.
