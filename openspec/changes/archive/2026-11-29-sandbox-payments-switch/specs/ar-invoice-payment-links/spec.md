# Delta: ar-invoice-payment-links

## ADDED Requirements

### Requirement: An administrator can hand out the sandbox checkout (REQ-RPL-007)

Shillinq SHALL offer an administrator setting "Sandbox payments", off by default. While it is off, a payment integriq creates on its log provider SHALL stay dormant as REQ-RPL-002 requires. While it is on, such a payment SHALL be treated as live: the request SHALL store the checkout integriq returned and its provider payment id, so the payer can open integriq's sandbox checkout and the payment is recorded through integriq's status event like any other (REQ-RPL-003). The setting SHALL NOT change how payments on a live provider are handled.

#### Scenario: Off by default, no link

- GIVEN a fresh install whose integriq source uses its log provider
- WHEN a payment request is raised
- THEN the request carries no link

#### Scenario: On, the sandbox checkout is handed out

- GIVEN an administrator turned Sandbox payments on
- AND integriq's source uses its log provider
- WHEN a payment request of EUR 25.00 is raised
- THEN the request carries integriq's sandbox checkout as its payment link
- AND when the payer opens it, the request is recorded as paid

#### Scenario: A capture that cannot be booked is surfaced, not dropped

- GIVEN a payment request raised on an object whose request type has no bookable revenue account
- WHEN integriq reports the payment as captured
- THEN the request is in `captured_unapplied` with the reason it could not be booked
