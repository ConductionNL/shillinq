# Delta: ar-invoice-payment-links

## ADDED Requirements

### Requirement: The payer returns to the app that raised the request (REQ-RPL-008)

A payment request raised through the payment-request leaf MAY carry a `returnUrl`. Shillinq SHALL use it as the provider session's return address when it is an absolute http(s) URL on the instance's own scheme, host and port. Any other value SHALL be ignored, and the configured payer return URL, or else the instance root, SHALL be used. The return address SHALL NOT be stored on the request.

#### Scenario: The portal fee returns to the portal page

- GIVEN dossiq raises a leges request of EUR 25.00 for a resident with the return address of the portal's request page on this instance
- WHEN the resident completes the payment
- THEN the provider sends the resident back to that page

#### Scenario: A foreign return address is ignored

- GIVEN a request raised with a return address on another host
- WHEN its payment link is created
- THEN the session returns to the configured payer return URL, or to the instance root
