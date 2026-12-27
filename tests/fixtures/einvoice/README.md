# E-invoicing conformance fixtures

`scripts/einvoice/check-cii.sh` checks these in the `E-invoicing conformance` workflow.

- `cii/valid-*.xml` must pass the EN 16931 CII business rules.
- `cii/invalid-*.xml` must fail; the file name says which rule it breaks.

`cii/valid-en16931.xml` is `CII_business_example_01.xml` from the CEN EN 16931 validation artefacts, release 1.3.15 (ConnectingEurope/eInvoicing-EN16931, EUPL-1.2). `cii/invalid-br-co-16.xml` is the same invoice with the amount due changed to 99999.99, so the amount due no longer equals the total minus the paid amount (BR-CO-16).
