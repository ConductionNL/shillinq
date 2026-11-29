# Tasks: portal-employer-invoices

Kind: code. Size S. Dependency of learniq `academy-invoices-on-the-portal` T3.

## Implementation tasks

### Task 1: The employer manifest
- **spec_ref**: `openspec/changes/portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Portal/PortalContributionProvider.php`, `tests/Unit/Portal/fixtures/portal-contribution-golden.json`
- **acceptance_criteria**:
  - GIVEN a subject with audience `employer` THEN the manifest is labelled "Facturen", lists `salesInvoices` and `paymentRequests` scoped by `customerMasterId`, and carries only `pay`
- [x] Implement
- [x] Test (PHPUnit, golden recorded for `employer`)

### Task 2: The pay receiver accepts employers
- **spec_ref**: `openspec/changes/portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Controller/PortalPaymentInitiationController.php`, `lib/Service/Payment/PortalPaymentSessionService.php`
- **acceptance_criteria**:
  - GIVEN an employer assertion whose portal account carries the invoice's customer WHEN pay is chosen THEN a checkout is opened
  - GIVEN the same subject under an audience whose account does not carry it THEN it is refused
- [x] Implement
- [x] Test (PHPUnit)
- [ ] Live: learniq `academy-invoices-on-the-portal` T3 walk with portaliq's employer audience
