# Proposal: payer-returns-to-the-raising-app

## Why

A payment link always sends the payer back to one address: the configured `portal_payment_redirect_url`, or the instance root. When another app raises the request for a resident (dossiq's portal fee, `createAsApp`), the resident lands on that address after paying, not on the page they paid from.

Found live on 29 Nov 2026 in buildiq `forms-fee-on-submit` T07: the portal sends its return address, dossiq raises the leges request, and integriq's sandbox checkout settles it. The payer then lands on `/` instead of the portal request page, so the portal never shows "Paid".

## What changes

- A payment request raised through the leaf (`create` / `createAsApp`) may carry an optional `returnUrl`.
- The provider session uses it as its `redirectUrl` when it is an absolute http(s) URL on this instance's own scheme, host and port.
- Any other value is ignored, and the configured return URL or the instance root is used as before. A request can never turn the checkout into a redirect to another site.
- The return address is used for the session only. It is not stored on the request.
- Found on the same walk: integriq's payment status event, raised in the resident's request without a session, never reached the request. The listener guard looked the integriq register up under the request's active organisation and found nothing. The guard now reads the register and schema slug without the organisation filter. It only compares a slug.

## Out of scope

- Portals on their own domain. Their return address is on another origin and stays ignored until a list of trusted portal hosts is decided.
- Passing the address on from dossiq. That is dossiq's half: its `payFee` forwards the portal's `returnUrl`.
