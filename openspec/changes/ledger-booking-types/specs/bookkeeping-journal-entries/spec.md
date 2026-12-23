## ADDED Requirements

### Requirement: A booking has a type that fixes the side of every line (REQ-LBT-001)

A booking SHALL have one of seven booking types. The type SHALL fix the side of the main ledger and of the lines as in design D1, and a negative line amount SHALL flip the side of that line.

#### Scenario: An invoice sent debits receivables gross
- GIVEN a booking of type "invoice sent" on the receivables ledger with one line of 10,000.00 excluding VAT at the high rate
- WHEN it is turned into journal lines
- THEN the receivables ledger is debited 12,100.00, the revenue ledger credited 10,000.00 and the output-VAT ledger credited 2,100.00

#### Scenario: A credit note flips the sides
- GIVEN a booking of type "invoice sent" with one line of -1,000.00 excluding VAT at the high rate
- WHEN it is turned into journal lines
- THEN the revenue and output-VAT ledgers are debited and the receivables ledger is credited 1,210.00

### Requirement: The VAT line is generated from the VAT code (REQ-LBT-002)

A line SHALL carry a VAT code, and the booking SHALL say whether its amounts include or exclude VAT. The VAT line SHALL be generated on the VAT code's own ledger. Booking types that settle an open item SHALL carry no VAT line.

#### Scenario: An including amount is split into net and VAT
- GIVEN a booking of type "money spent" with one line of 121.00 including VAT at the high rate
- WHEN it is turned into journal lines
- THEN the cost ledger is debited 100.00, the input-VAT ledger debited 21.00 and the bank ledger credited 121.00

#### Scenario: Reverse charge nets to zero
- GIVEN a booking of type "invoice received" with a line under a reverse-charge VAT code
- WHEN it is turned into journal lines
- THEN the VAT is booked both as owed and as deductible and the supplier is credited the net amount

### Requirement: An entry that does not balance is refused (REQ-LBT-003)

The debit total of a journal entry SHALL equal its credit total, counted in cents. An entry that does not balance SHALL be refused and nothing SHALL be stored for it.

#### Scenario: An unbalanced memorial is refused
- GIVEN a memorial booking whose debit lines total 100.00 and credit lines total 99.99
- WHEN it is turned into journal lines
- THEN it is refused with both totals named
