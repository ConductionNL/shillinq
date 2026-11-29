# Tasks: sandbox-payments-switch

Kind: code. Size S. Dependency of buildiq `forms-fee-on-submit` T07; partner of integriq `payment-sandbox-checkout`.

## Implementation tasks

### Task 1: The setting
- **spec_ref**: `openspec/changes/sandbox-payments-switch/specs/ar-invoice-payment-links/spec.md#requirement-an-administrator-can-hand-out-the-sandbox-checkout-req-rpl-007`
- **files**: `lib/Service/SettingsService.php`, `src/views/settings/AdminRoot.vue`
- **acceptance_criteria**:
  - GIVEN a fresh install THEN `sandbox_payments` is unset, which reads as off
  - GIVEN an admin turns the switch on THEN `sandbox_payments` is stored `true`; any value other than true/false is refused
- [x] Implement
- [x] Test (PHPUnit)

### Task 2: The adapter hands out the sandbox checkout
- **spec_ref**: `openspec/changes/sandbox-payments-switch/specs/ar-invoice-payment-links/spec.md#requirement-an-administrator-can-hand-out-the-sandbox-checkout-req-rpl-007`
- **files**: `lib/Service/External/Integriq/IntegriqPaymentAdapter.php`
- **acceptance_criteria**:
  - GIVEN the switch off WHEN integriq answers with its log provider THEN the result is dormant (unchanged)
  - GIVEN the switch on WHEN integriq answers with its log provider and a checkout THEN the result is live with that checkout, marked `sandbox`
- [x] Implement
- [x] Test (PHPUnit)
- [ ] Live: buildiq `forms-fee-on-submit` T07 walk on a sandbox instance

### Task 3: integriq's status event reaches the request (found live 29 Nov)
- **spec_ref**: `openspec/changes/sandbox-payments-switch/specs/ar-invoice-payment-links/spec.md#requirement-an-administrator-can-hand-out-the-sandbox-checkout-req-rpl-007`
- **files**: `lib/Service/PaymentReconciliationService.php`, `lib/Settings/register.d/ar-invoice-payment-links.json`
- **acceptance_criteria**:
  - GIVEN integriq's sessionless status event WHEN the request is looked up THEN the organisation scope does not hide it, and the ObjectEntity row OpenRegister returns is read through its serialised form (before: every capture through integriq was skipped, "Cannot use object of type ObjectEntity as array" or not-found)
  - GIVEN a capture whose receipt cannot be booked WHEN it is reconciled from `pending` THEN the request lands in `captured_unapplied` (before: the lifecycle refused `pending -> captured_unapplied` and the capture was dropped, against REQ-APL-005)
- [x] Implement
- [x] Test (PHPUnit; live in a sandbox: raise -> sandbox checkout -> integriq paid -> request captured_unapplied without a ledger)
