# Delta: school-contributions

## ADDED Requirements

### Requirement: A charge may carry a VAT rate (REQ-SCON-015)

The raise call SHALL accept an optional `vatRate`, a percentage from 0 to 100. Without it, or with 0, the invoice line SHALL stay VAT-exempt (category E, rate 0) and net, gross and the payment request amount SHALL be the amount, as for every school contribution. With a rate above 0 the amount SHALL be read as the price excluding VAT: the invoice SHALL carry `netAmount` equal to the amount, `vatAmount` equal to the amount times the rate rounded to cents, `grossAmount` equal to their sum, and one line of category S with that rate; the payment request SHALL ask the gross amount. A `vatRate` that is not a number from 0 to 100 SHALL refuse the call whole.

#### Scenario: A school contribution stays exempt

- GIVEN a raise call of 60 euro without `vatRate`
- WHEN the raise runs
- THEN the invoice carries 60 net, 0 VAT and 60 gross on one line of category E
- @e2e exclude API-only, no screen in this change; covered by `ContributionInvoiceBuilderTest::testAChargeWithoutARateIsExempt`

#### Scenario: A course booking is invoiced with VAT

- GIVEN a raise call for a course booking of 450 euro with `vatRate` 21
- WHEN the raise runs
- THEN the invoice carries 450 net, 94.50 VAT and 544.50 gross on one line of category S with rate 21
- AND the payment request asks 544.50
- @e2e exclude API-only, no screen in this change; covered by `ContributionInvoiceBuilderTest::testAChargeWithARateCarriesTheVat` and `ContributionRaiseServiceTest::testARatedChargeAsksTheAmountIncludingVat`

#### Scenario: A malformed rate is refused

- GIVEN a raise call with `vatRate` 101
- WHEN the raise runs
- THEN nothing is written and the call is refused naming the vatRate
- @e2e exclude input validation; covered by `ContributionInvoiceBuilderTest::testAMalformedRateIsRefused`
