# Delta: bookkeeping-einvoicing-ubl-peppol

## ADDED Requirements

### Requirement: REQ-EINV-011: The invoice PDF of the CII profile SHALL be PDF/A-3 Factur-X

When the app setting `einvoice_xml_profile` is `facturx-en16931-cii`, the invoice
PDF that shillinq mails (the invoice mail and the dunning reminder) SHALL be a
PDF/A-3b document: it embeds an sRGB ICC output intent and every font it uses,
attaches the invoice's Factur-X EN 16931 CII XML as `factur-x.xml` with
`AFRelationship=Alternative`, and declares `pdfaid:part` 3 and
`pdfaid:conformance` B plus the Factur-X XMP block (`fx:ConformanceLevel`
`EN 16931`) with its PDF/A extension schema. It MUST pass veraPDF's PDF/A-3b
check in the E-invoicing conformance job, on a fixture a unit test proves is the
generator's own output. With any other setting the PDF SHALL stay the hybrid of
REQ-EINV-002: the UBL attached as `ubl-invoice.xml` and no `pdfaid` claim.

#### Scenario: The PDF is PDF/A-3 and says so honestly

@e2e exclude covered by tests/Unit/Service/InvoicePdfFacturXTest.php::testTheOutputIsTheConformanceFixture and ::testThePdfIsPdfA3WithTheCiiAttachedAsFacturX, tests/Unit/Service/EInvoice/InvoiceXmlProfileTest.php::testTheInvoicePdfFollowsTheProfile, tests/Unit/Service/InvoiceSendingServiceTest.php::testTheCiiProfileMailsTheFacturXPdf and tests/Unit/Service/Dunning/MailDunningChannelAdapterTest.php::testTheCiiProfileAttachesTheFacturXPdf (phpunit); tests/fixtures/einvoice/pdf/valid-shillinq-facturx.pdf passes scripts/einvoice/check-pdfa3.sh in the E-invoicing conformance job. Pure document generation, no page.

- GIVEN an invoice with the CII profile switched on
- WHEN its PDF is generated
- THEN it embeds an ICC output intent and its fonts, attaches the CII XML as factur-x.xml, declares pdfaid part 3, and passes veraPDF
- AND with the profile off, the PDF keeps ubl-invoice.xml and makes no pdfaid claim
