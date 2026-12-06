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
- [x] Live: buildiq `forms-fee-on-submit` T07 walk lands on the portal request page as paid (29 Nov 2026 18:43Z, NC 34.0.6 on MariaDB behind an https front, OpenRegister main, portaliq#3030, this branch, dossiq `cloud/b-buildiq-dep-payment-state-as-app`, integriq and buildiq development: `tests/e2e/forms-fee-on-submit.spec.ts` 3 passed with `BUILDIQ_E2E_PAY_WALK=1`; before task 4 the page showed no state, because `feeStatus` read `notRequired`)

### Task 3: An integriq status event raised without a session reaches the request (found live 29 Nov)
- **spec_ref**: `openspec/changes/payer-returns-to-the-raising-app/specs/ar-invoice-payment-links/spec.md#requirement-the-payer-returns-to-the-app-that-raised-the-request-req-rpl-008`
- **files**: `lib/Service/ListenerSchemaResolver.php`
- **acceptance_criteria**:
  - GIVEN integriq stores a payment status CloudEvent in a request without a session (the resident opening the sandbox checkout, a provider webhook) WHEN shillinq's listener checks that the event is integriq's THEN the register and schema are read without RBAC and without the organisation filter, and the event is reconciled
  - Before this fix the lookup ran under the request's active organisation. It found nothing ("Did expect one result but found none"), and every such event was dropped silently, so the request stayed `pending`.
- [x] Implement
- [x] Test (PHPUnit)

### Task 4: An app reads the requests on its own object as the system (found live 29 Nov, T07 walk)
- **spec_ref**: `openspec/changes/payer-returns-to-the-raising-app/specs/object-payment-requests/spec.md#requirement-an-app-reads-the-requests-on-its-own-object-as-the-system-req-sopr-012`
- **files**: `lib/Integration/PaymentRequestLeafProvider.php`, `lib/Kernel/Contracts/PaymentRequestLeafProviderInterface.php`
- **acceptance_criteria**:
  - GIVEN dossiq granted `payment.request` WHEN it calls `listAsApp` for its case with nobody signed in THEN the case's requests are read as the system and listed; another case's are not
  - GIVEN an app without the grant, or not enabled THEN 403 and nothing is read
  - Before this, dossiq's `feeStatus` (the portal's live payment state) and its hourly projection read `list()` under the caller's rights and organisation, saw none of the requests `createAsApp` had written as the system, and answered `notRequired` for a paid case.
- [x] Implement
- [x] Test (PHPUnit `PaymentRequestLeafProviderTest::testAGrantedAppListsTheRequestsOnItsObjectAsTheSystem`, `testAnAppThatIsNotGrantedIsRefusedAReadAndNothingIsRead`)
