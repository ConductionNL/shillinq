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

### Task 3: The employer's invoices follow the session company
- **spec_ref**: `openspec/changes/portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Portal/PortalContributionProvider.php`, `lib/Portal/PortalSubjectResolver.php`, `lib/Service/Payment/PortalPaymentSessionService.php`
- **depends on**: portaliq#2985 (`scope-by-the-session-company`, merged): `scopeClaim: "session.kvk"` and the `kvk` assertion claim
- **acceptance_criteria**:
  - GIVEN an employer session for KVK 12345678 THEN `salesInvoices` and `paymentRequests` list the rows of the customers with that `kvkNumber` (join on `CustomerMaster`), and `pay` declares `scopeClaim: "session.kvk"`
  - GIVEN the assertion's `kvk` names another company, or is absent THEN pay is refused and nothing is written
- [x] Implement
- [x] Test (PHPUnit: `PortalContributionProviderTest::testTheEmployerManifestListsTheInvoicesAndThePayAction`, `PortalPaymentSessionServiceTest::testAnEmployerPaysAnIssuedInvoice`, `testAnEmployerPaysOnlyForItsSessionCompany`; golden re-recorded)

### Task 4: The raise registers the employer's company by its KVK number
- **spec_ref**: `openspec/changes/portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Service/ContributionDebtorResolver.php`
- **acceptance_criteria**:
  - GIVEN a debtor with `kvkNumber` 12345678 and a customer with that number in the administration THEN that customer is billed, before any email match
  - GIVEN no such customer THEN the customer created carries `kvkNumber`, so the employer's session.kvk scope lists its invoices
- [x] Implement
- [x] Test (PHPUnit: `ContributionDebtorResolverTest::testACompanyIsFoundByItsKvkNumberBeforeItsEmail`, `testANewCompanyCarriesItsKvkNumber`)
