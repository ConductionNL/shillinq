# Proposal: portal-employer-invoices

## Why

learniq bills academy course bookings to the employer that booked them, through shillinq's contribution raise with the employer as the debtor (learniq `academy-invoices-on-the-portal` T3). Shillinq's portal contribution serves `customer`, `supplier`, `accountant` and `parent`, so an employer signing in to the portal sees no invoice at all and cannot pay.

Decided 29 Nov 2026 (coordinator, delegated by Ruben, option (a) of the learniq `academy-invoices-on-the-portal` question): for T3 shillinq's portal contribution adds the `employer` audience.

## What changes

- `PortalContributionProvider` declares the audience `employer` and answers it with a manifest labelled "Facturen": the customer's `salesInvoices` and `paymentRequests` collections unchanged (scope `customerMasterId` claim, the claim the raise links to the employer's portal account), and only the `pay` action. No quotes, orders, contracts, voluntary notice or decline.
- The pay receiver (`PortalPaymentInitiationController`, `PortalPaymentSessionService`) accepts the `employer` audience. Ownership is checked exactly as for a customer or a parent: the employer's own portal account must carry the invoice's customer.

## Out of scope

The employer audience itself in portaliq and learniq's raise (learniq T2/T3).
