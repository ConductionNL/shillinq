# Delta: bookkeeping-einvoicing-ubl-peppol

## MODIFIED Requirements

### Requirement: REQ-EINV-008 — Factur-X/ZUGFeRD (UN/CEFACT CII) invoice XML is produced behind a profile setting

The system SHALL render an issued `ARInvoice` as a UN/CEFACT Cross Industry
Invoice (CII D16B) in the Factur-X / ZUGFeRD EN 16931 profile
(`GuidelineSpecifiedDocumentContextParameter/ID` = `urn:cen.eu:en16931:2017`)
when the app setting `einvoice_xml_profile` is `facturx-en16931-cii`. Any other
value, an absent setting included, MUST keep the NLCIUS UBL 2.1 output of
REQ-EINV-001 unchanged. The setting governs the invoice XML file stored beside
a sent invoice. Peppol transmission MUST keep sending NLCIUS UBL, because Peppol
BIS Billing 3.0 is a UBL format. The hybrid PDF MUST keep embedding UBL under
`ubl-invoice.xml` and MUST NOT assert PDF/A conformance, because it is not yet
a PDF/A-3 document.

The CII output MUST pass the EN 16931 CII business rules in the E-invoicing
conformance job: the job validates fixtures that a unit test proves are the
generator's own output.

#### Scenario: CII output validates

@e2e exclude covered by tests/Unit/Service/EInvoice/ArInvoiceCiiMapperTest.php::testTheOutputIsTheConformanceFixture and ::testTheInvoiceFieldsMapToCii, and tests/Unit/Service/EInvoice/InvoiceXmlProfileTest.php::testTheCiiProfileRendersCii (phpunit); the fixtures tests/fixtures/einvoice/cii/valid-shillinq-*.xml pass scripts/einvoice/check-cii.sh in the E-invoicing conformance job. Pure document generation, no page.

- GIVEN an invoice and the CII profile setting switched on
- WHEN the invoice XML is generated
- THEN it is CII and passes the conformance job
- AND the NLCIUS UBL output is unchanged when the setting is off

#### Scenario: NL/Peppol UBL delivery is unaffected

@e2e exclude covered by tests/Unit/Service/EInvoice/InvoiceXmlProfileTest.php::testEveryOtherSettingKeepsTheUblOutput (phpunit). Pure document generation, no page.

- GIVEN the profile setting absent, empty, `nlcius-ubl` or any unknown value
- WHEN an issued `ARInvoice` is rendered or sent over Peppol
- THEN the NLCIUS UBL 2.1 XML of REQ-EINV-001 is produced exactly as before
