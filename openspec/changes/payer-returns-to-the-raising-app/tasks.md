# Tasks: payer-returns-to-the-raising-app

Kind: code. Size S. Dependency of buildiq `forms-fee-on-submit` T07. Partner of dossiq `portal-fee-return-address`.

## Implementation tasks

### Task 1: The link creator takes a return address on this instance
- **spec_ref**: `openspec/changes/payer-returns-to-the-raising-app/specs/ar-invoice-payment-links/spec.md#requirement-the-payer-returns-to-the-app-that-raised-the-request-req-rpl-008`
- **files**: `lib/Service/Payment/PaymentLinkCreator.php`
- **acceptance_criteria**:
  - GIVEN a return address on the instance's own scheme, host and port THEN the session's `redirectUrl` is that address
  - GIVEN any of these return addresses THEN it is ignored and the configured URL, else the root, is used:
    - another host, scheme or port
    - one with user info
    - a relative or protocol-relative URL
    - a non-http scheme
- [x] Implement
- [x] Test (PHPUnit)

### Task 2: The leaf passes the raising app's return address on
- **spec_ref**: `openspec/changes/payer-returns-to-the-raising-app/specs/ar-invoice-payment-links/spec.md#requirement-the-payer-returns-to-the-app-that-raised-the-request-req-rpl-008`
- **files**: `lib/Integration/PaymentRequestLeafProvider.php`
- **acceptance_criteria**:
  - GIVEN `create` or `createAsApp` with a `returnUrl` THEN the link creator receives it, and the stored request carries no `returnUrl`
- [x] Implement
- [x] Test (PHPUnit)
- [ ] Live: buildiq `forms-fee-on-submit` T07 walk lands on the portal request page as paid

### Task 3: An integriq status event raised without a session reaches the request (found live 29 Nov)
- **spec_ref**: `openspec/changes/payer-returns-to-the-raising-app/specs/ar-invoice-payment-links/spec.md#requirement-the-payer-returns-to-the-app-that-raised-the-request-req-rpl-008`
- **files**: `lib/Service/ListenerSchemaResolver.php`
- **acceptance_criteria**:
  - GIVEN integriq stores a payment status CloudEvent in a request without a session (the resident opening the sandbox checkout, a provider webhook) WHEN shillinq's listener checks that the event is integriq's THEN the register and schema are read without RBAC and without the organisation filter, and the event is reconciled
  - Before this fix the lookup ran under the request's active organisation. It found nothing ("Did expect one result but found none"), and every such event was dropped silently, so the request stayed `pending`.
- [x] Implement
- [x] Test (PHPUnit)
