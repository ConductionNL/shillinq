# Tasks: portal-employer-invoices

Kind: code. Size S. Dependency of learniq `academy-invoices-on-the-portal` T3.

## Implementation tasks

### Task 1: The employer manifest
- **spec_ref**: `openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Portal/PortalContributionProvider.php`, `tests/Unit/Portal/fixtures/portal-contribution-golden.json`
- **acceptance_criteria**:
  - GIVEN a subject with audience `employer` THEN the manifest is labelled "Facturen", lists `salesInvoices` and `paymentRequests` scoped by `customerMasterId`, and carries only `pay`
- [x] Implement
- [x] Test (PHPUnit, golden recorded for `employer`)

### Task 2: The pay receiver accepts employers
- **spec_ref**: `openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Controller/PortalPaymentInitiationController.php`, `lib/Service/Payment/PortalPaymentSessionService.php`
- **acceptance_criteria**:
  - GIVEN an employer assertion whose portal account carries the invoice's customer WHEN pay is chosen THEN a checkout is opened
  - GIVEN the same subject under an audience whose account does not carry it THEN it is refused
- [x] Implement
- [x] Test (PHPUnit)
- [x] Live: learniq `academy-invoices-on-the-portal` T3 walk with portaliq's employer audience
  - Walked 29 Nov 2026 in the sandbox (Nextcloud 34.0.6, MariaDB, OpenRegister main, shillinq/portaliq/learniq/integriq development; shillinq `sandbox_payments` on, an integriq log-provider payment source). learniq's own raise (`BookingInvoiceRequest::requestFor()`) on confirmed booking I-2026-0412 (3 x F-gassen: herhaling en examen, EUR 450 excl. 21% VAT) for Jansen Installatietechniek BV, KvK 09412000: one issued ARInvoice of EUR 1,633.50 (1,350.00 + 283.50 VAT) on the customer registered with that KvK number, booking `invoiceRef` stored with `invoiceStatus` open. An employer portal session for KvK 09412000 (minted through portaliq's `issueSession()` with provider eherkenning, as a broker login does) lists that invoice and its payment request under "Facturen"; a session for KvK 12345678 lists neither.
  - Found live and fixed here: OpenRegister answers `findAll()` with ObjectEntity rows, so `PortalSubjectResolver::idsOfCompany()` found no customer for any company and every employer pay was refused, `firstAccountClaims()` read an entity as an array, and `PortalPaymentSessionService::pendingPaymentRequest()` returned the entity (TypeError, 502) and `mintOrReusePaymentRequest()` cast a saved entity to an array. With the fix, pay for KvK 09412000 answers the sandbox checkout, pay for KvK 12345678 answers 403.
  - Not verified: the settled edge (invoice paid, booking `invoiceStatus` paid). The sandbox return captures the payment request, but `PaymentReconciliationService` reads the invoice in the caller's organisation (pinned in d57d1095f) and the return has no user, so the request ends `captured_unapplied`. Queued as a question for Ruben (COORDINATOR-QUEUE.md, 29 Nov 2026).

### Task 3: The employer's invoices follow the session company
- **spec_ref**: `openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Portal/PortalContributionProvider.php`, `lib/Portal/PortalSubjectResolver.php`, `lib/Service/Payment/PortalPaymentSessionService.php`
- **depends on**: portaliq#2985 (`scope-by-the-session-company`, merged): `scopeClaim: "session.kvk"` and the `kvk` assertion claim
- **acceptance_criteria**:
  - GIVEN an employer session for KVK 12345678 THEN `salesInvoices` and `paymentRequests` list the rows of the customers with that `kvkNumber` (join on `CustomerMaster`), and `pay` declares `scopeClaim: "session.kvk"`
  - GIVEN the assertion's `kvk` names another company, or is absent THEN pay is refused and nothing is written
- [x] Implement
- [x] Test (PHPUnit: `PortalContributionProviderTest::testTheEmployerManifestListsTheInvoicesAndThePayAction`, `PortalPaymentSessionServiceTest::testAnEmployerPaysAnIssuedInvoice`, `testAnEmployerPaysOnlyForItsSessionCompany`; golden re-recorded)

### Task 4: The raise registers the employer's company by its KVK number
- **spec_ref**: `openspec/changes/archive/2026-11-29-portal-employer-invoices/specs/portal-contribution/spec.md#requirement-an-employer-sees-and-pays-the-invoices-billed-to-their-organisation-req-spc-023`
- **files**: `lib/Service/ContributionDebtorResolver.php`
- **acceptance_criteria**:
  - GIVEN a debtor with `kvkNumber` 12345678 and a customer with that number in the administration THEN that customer is billed, before any email match
  - GIVEN no such customer THEN the customer created carries `kvkNumber`, so the employer's session.kvk scope lists its invoices
- [x] Implement
- [x] Test (PHPUnit: `ContributionDebtorResolverTest::testACompanyIsFoundByItsKvkNumberBeforeItsEmail`, `testANewCompanyCarriesItsKvkNumber`)
