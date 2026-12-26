# commercial-invoice-facts Specification

**Status**: done
**Scope**: shillinq
**OpenSpec changes**:
- commercial-invoice-facts (2026-12-16, archived)

## Purpose

The facts the commercial dashboard reads from `ARInvoice`: a late issued invoice
becomes overdue every day, an invoice records when it was paid, and an invoice can
name the pipelinq lead or contract it comes from.

## Requirements

### Requirement: An issued invoice past its due date becomes overdue every day

The system SHALL move every `ARInvoice` in `lifecycleState` `issued` whose `dueDate` is before the current date to `overdue` through the `mark-overdue` transition, once a day, for every administration, whether automatic reminders are on or not.

#### Scenario: due yesterday
@e2e exclude covered by tests/Unit/Scenario/CommercialInvoiceFactsScenariosTest.php::testDueYesterday (phpunit)

- **GIVEN** an issued invoice with dueDate yesterday
- **WHEN** the daily job runs
- **THEN** its lifecycleState is overdue

#### Scenario: paid or cancelled invoices stay
@e2e exclude covered by tests/Unit/Scenario/CommercialInvoiceFactsScenariosTest.php::testPaidOrCancelledInvoicesStay (phpunit)

- **GIVEN** an invoice in paid, cancelled or written-off with a past dueDate
- **WHEN** the daily job runs
- **THEN** its lifecycleState is unchanged

### Requirement: An invoice records when it was paid

The system SHALL set `ARInvoice.paidAt` to the moment the invoice moves to `paid` through `mark-paid` or `pay-overdue`, whichever code path moves it, and SHALL leave it empty while the invoice is not paid.

#### Scenario: settled by the last payment
@e2e exclude covered by tests/Unit/Scenario/CommercialInvoiceFactsScenariosTest.php::testSettledByTheLastPayment (phpunit)

- **GIVEN** an issued invoice
- **WHEN** the payment that settles it moves it to paid
- **THEN** paidAt holds the moment of that transition

#### Scenario: partial payment
@e2e exclude covered by tests/Unit/Scenario/CommercialInvoiceFactsScenariosTest.php::testPartialPayment (phpunit)

- **GIVEN** an issued invoice with amountDue 100
- **WHEN** a payment of 40 is booked and the invoice stays issued
- **THEN** paidAt stays empty

### Requirement: An invoice can name the lead or contract it comes from

The system SHALL offer optional typed references `sourceLead` and `sourceContract` on `ARInvoice`, and SHALL keep `relatedOpportunityReference` working unchanged.

#### Scenario: string reference holds a lead UUID
@e2e exclude covered by tests/Unit/Scenario/CommercialInvoiceFactsScenariosTest.php::testStringReferenceHoldsALeadUuid (phpunit)

- **GIVEN** an invoice saved with relatedOpportunityReference set to the UUID of an existing pipelinq lead
- **WHEN** it is saved
- **THEN** sourceLead holds that UUID and relatedOpportunityReference is unchanged
