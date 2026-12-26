# Proposal: portal-client-strip-cards

## Why
Mijn Conduction shows a client its strip cards (board conduction/PtStripCards): hours bought, used and left, and until when the card is valid. integriq already syncs the strippenkaarten from Tempo into shillinq as prepaid `RetainerPool` objects (`poolKind` prepaid). The portal cannot read them yet.

## What changes
- Shillinq contributes `myStripCards` to the portal audience `client`. It reads the prepaid pools whose `clientId` is the debtor code (`customerId`) of the customer whose `externalReference` is the account's `pipelinq.clientId` claim, with a one-hop join on CustomerMaster.
- The collection is not listable, like `myBilling`. It is a row set the site reads, so no menu page appears.
- Labels in Dutch: Strippenkaarten, Uren gekocht, Uren over, Geldig tot.

## Not in this change
- Bookings per card (`RetainerDrawdown`, by `poolId`) need a second hop. That follows in a separate change.
- Data: a customer's `customerId` must equal the Tempo customer key integriq writes in `clientId`. That is a data step on the instance, not code.
