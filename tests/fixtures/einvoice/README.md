# E-invoicing conformance fixtures

`scripts/einvoice/check-cii.sh` checks these in the `E-invoicing conformance` workflow.

- `cii/valid-*.xml` must pass the EN 16931 CII business rules.
- `cii/invalid-*.xml` must fail; the file name says which rule it breaks.

`cii/valid-en16931.xml` is `CII_business_example_01.xml` from the CEN EN 16931 validation artefacts, release 1.3.15 (ConnectingEurope/eInvoicing-EN16931, EUPL-1.2). `cii/invalid-br-co-16.xml` is the same invoice with the amount due changed to 99999.99, so the amount due no longer equals the total minus the paid amount (BR-CO-16).

`cii/valid-shillinq-domestic.xml` and `cii/valid-shillinq-intra-community.xml` are shillinq's own output: `ArInvoiceCiiMapper` renders the invoices in `tests/Unit/Service/EInvoice/fixtures/cii-*-invoice.json`, and `ArInvoiceCiiMapperTest::testTheOutputIsTheConformanceFixture` fails when the generator's output and these files drift apart. After a deliberate change to the generator, regenerate them from those invoices.

`scripts/einvoice/check-pdfa3.sh` checks the PDFs against PDF/A-3b with veraPDF.

- `pdf/valid-*.pdf` must be PDF/A-3b compliant.
- `pdf/invalid-*.pdf` must fail; the file name says which rule it breaks.

Both come from the veraPDF test corpus (veraPDF/veraPDF-corpus, `PDF_A-3b/6.8 Embedded files`, CC BY 4.0). `pdf/valid-pdfa3b-embedded-file.pdf` is `veraPDF test suite 6-8-t02-pass-a.pdf`, a PDF/A-3b with an embedded file. `pdf/invalid-no-afrelationship.pdf` is `veraPDF test suite 6-8-t01-fail-a.pdf`, whose file specification has no `AFRelationship` (rule 6.8-3).
