# Spec: invoice-from-time-and-expense (delta)

## ADDED Requirements

### Requirement: REQ-H2H-IFT-001 · Ticked hours are humaniq time entries

`POST /api/v1/invoices/generate` SHALL accept ticked humaniq `TimeEntry` uuids,
read once per request and only for a project that is one of the customer's
engagements. It SHALL bill the approved, billable entries with hours at the
person's assignment rate. Without humaniq the uuids SHALL stay foreign and the
request SHALL be refused, never priced at zero (REQ-H2H-002).

#### Scenario: A project manager bills ticked humaniq hours

- **GIVEN** humaniq holds 6 approved, billable hours of Sanne Visser on project Renovatie Kade 12 in October 2026
- **AND** the project is an engagement of customer Woningcorporatie Het Anker
- **WHEN** the project manager ticks those hours on the Generate invoice page and chooses Save as draft
- **THEN** the draft invoice carries one line for the 6 hours at Sanne Visser's assignment rate

#### Scenario: Hours of another customer's project are not billed

- **GIVEN** a ticked humaniq time entry on a project that is not one of the customer's engagements
- **WHEN** the invoice is generated
- **THEN** the entry is refused as a foreign line and no line is written for it

#### Scenario: Without humaniq nothing is priced

- **GIVEN** humaniq does not answer
- **WHEN** the project manager generates an invoice for ticked humaniq uuids
- **THEN** the request is refused, naming the hours as unavailable, and no draft holds a zero-hour line
