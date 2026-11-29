# Proposal: sandbox-payments-switch

## Why

With integriq's log provider, shillinq raises a payment request but never hands out a checkout (REQ-RPL-002: no fake link). That is right in production, but it means no sandbox or CI instance can walk a fee from raised to paid: buildiq `forms-fee-on-submit` T07 cannot pass.

Decided 29 Nov 2026 (coordinator, delegated by Ruben, option (a) of the buildiq T07 question): shillinq gets an admin switch "Sandbox payments", off by default, that hands out the log provider's sandbox checkout; integriq's log provider settles the payment when the payer returns through it (integriq change `payment-sandbox-checkout`).

## What changes

- A new app setting `sandbox_payments` (`true`/`false`, default `false`) on the Configuration section of the admin page, as a switch.
- With the switch on, a payment that integriq creates on its log provider is treated as live: the request stores its sandbox checkout, the portal pay action opens it, and integriq's status event marks it paid when the payer returns.
- With the switch off (the default) nothing changes: a log-provider payment stays dormant and no link is handed out.

## Out of scope

The sandbox checkout itself (integriq). Live providers are unchanged by the switch.
