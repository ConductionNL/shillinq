# Tasks: contribution-charge-vat

Kind: code. Size S. Dependency of learniq `academy-invoices-on-the-portal` T2.

## Implementation tasks

### Task 1: The charge takes an optional VAT rate
- **spec_ref**: `openspec/changes/contribution-charge-vat/specs/school-contributions/spec.md#requirement-a-charge-can-carry-a-vat-rate-req-scon-015`
- **files**: `lib/Service/ContributionInvoiceBuilder.php`, `openspec/changes/contribution-charge-vat/contract.md`
- **acceptance_criteria**:
  - GIVEN a raise without `vatRate` THEN the invoice is VAT-free (category E) as before
  - GIVEN `vatRate` 21 and amount 450 THEN the invoice has net 450, VAT 94.50, gross 544.50, one line category S rate 21, and the request asks 544.50
  - GIVEN a `vatRate` that is not a number from 0 to 100 THEN the call is refused whole
- [x] Implement
- [x] Test (PHPUnit)
- [x] Contract v1.1 documents `vatRate`
