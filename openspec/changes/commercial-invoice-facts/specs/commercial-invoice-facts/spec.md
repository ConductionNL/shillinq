# commercial-invoice-facts

## ADDED Requirements

### Requirement: An issued invoice past its due date becomes overdue every day

The system SHALL move every `ARInvoice` in `lifecycleState` `issued` whose `dueDate` is before the current date to `overdue` through the `mark-overdue` transition, once a day, for every administration, whether automatic reminders are on or not.

#### Scenario: due yesterday
- **GIVEN** an issued invoice with dueDate yesterday
- **WHEN** the daily job runs
- **THEN** its lifecycleState is overdue

#### Scenario: paid or cancelled invoices stay
- **GIVEN** an invoice in paid, cancelled or written-off with a past dueDate
- **WHEN** the daily job runs
- **THEN** its lifecycleState is unchanged

### Requirement: An invoice records when it was paid

The system SHALL set `ARInvoice.paidAt` to the date of the payment that brings `amountDue` to zero, and SHALL clear it when a reversal makes `amountDue` positive again.

#### Scenario: settled by the last payment
- **GIVEN** an invoice with amountDue 100 and a payment of 100 on 2026-03-05
- **WHEN** the payment is booked
- **THEN** paidAt is 2026-03-05

#### Scenario: partial payment
- **GIVEN** an invoice with amountDue 100
- **WHEN** a payment of 40 is booked
- **THEN** paidAt stays empty

### Requirement: An invoice can name the lead or contract it comes from

The system SHALL offer optional typed references `sourceLead` and `sourceContract` on `ARInvoice`, and SHALL keep `relatedOpportunityReference` working unchanged.

#### Scenario: string reference holds a lead UUID
- **GIVEN** an invoice saved with relatedOpportunityReference set to the UUID of an existing pipelinq lead
- **WHEN** it is saved
- **THEN** sourceLead holds that UUID and relatedOpportunityReference is unchanged
