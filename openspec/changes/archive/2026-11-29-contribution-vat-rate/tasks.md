# Tasks: contribution-vat-rate

Kind: code. Size S. Dependency of learniq `academy-invoices-on-the-portal` T2.

## Implementation tasks

### Task 1: The charge takes a VAT rate
- **spec_ref**: `openspec/changes/archive/2026-11-29-contribution-vat-rate/specs/school-contributions/spec.md#requirement-a-charge-may-carry-a-vat-rate-req-scon-015`
- **files**: `lib/Service/ContributionInvoiceBuilder.php`, `lib/Service/ContributionRaiseService.php`
- **acceptance_criteria**:
  - GIVEN a call without `vatRate` THEN the invoice line is exempt (E, 0) and net = gross, as before
  - GIVEN a call of 450 with `vatRate` 21 THEN the invoice carries 450 net, 94.50 VAT, 544.50 gross on one S line, and the payment request asks 544.50
  - GIVEN a `vatRate` of -1, 101, true or text THEN the call is refused whole
- [x] Implement
- [x] Test (PHPUnit: `ContributionInvoiceBuilderTest`, `ContributionRaiseServiceTest`)
- [x] Contract delta: `contract.md` documents `vatRate` as `extracurricular-fee-to-shillinq` v1.1 (ported from the closed duplicate #3407)

### Task 2: Archive
- [x] Archive this change so REQ-SCON-015 syncs into `openspec/specs/school-contributions/spec.md`.
