# Delta: school-contributions

## ADDED Requirements

### Requirement: A charge can carry a VAT rate (REQ-SCON-015)

The contribution raise SHALL accept an optional `vatRate`, a percentage from 0 to 100, and SHALL refuse the call whole when it is anything else. With a rate above 0, the charge's amount and every recipient's own amount SHALL be the price excluding VAT: each invoice SHALL carry that amount as `netAmount`, the VAT on it rounded to cents as `vatAmount` and their sum as `grossAmount`, its line SHALL be standard-rated (category `S`) at that rate so issuing it books the VAT to output VAT, and the payment request SHALL ask the gross. Without a rate, or with rate 0, the invoice SHALL stay VAT-free (category `E`) as REQ-SCON-001 describes.

#### Scenario: An academy course billed with VAT

- GIVEN learniq raises a booking of EUR 450.00 with `vatRate` 21 for an employer
- WHEN the contribution is raised
- THEN the invoice has net EUR 450.00, VAT EUR 94.50 and gross EUR 544.50
- AND its one line is category S at 21%
- AND the payment request asks EUR 544.50

#### Scenario: A school contribution stays VAT-free

- GIVEN a school raises its ouderbijdrage of EUR 60.00 without `vatRate`
- WHEN the contribution is raised
- THEN the invoice has VAT EUR 0.00 and gross EUR 60.00, its line category E

#### Scenario: A malformed rate is refused

- GIVEN a raise with `vatRate` 121
- WHEN it is sent
- THEN it is refused with 400 naming `vatRate`, and nothing is written
