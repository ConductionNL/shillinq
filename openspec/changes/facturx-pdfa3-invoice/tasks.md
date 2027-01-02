# Tasks

- [x] ICC output intent and font embedding in InvoicePdfGenerator
  - [x] `PdfA3Writer`: output intent, embedded TrueType font, pdfaid XMP, trailer ID, associated file, with unit tests
  - [x] `scripts/einvoice/build-pdfa-resources.py` and `resources/pdfa/` (font subset, metrics, sRGB profile)
- [x] The factur-x.xml attachment and the XMP pdfaid block, only for the CII profile
  - [x] `InvoicePdfGenerator::generateFacturXPdf()` with the Factur-X XMP block
  - [x] `InvoiceXmlProfile::invoicePdf()`; the invoice mail and the dunning reminder attach its PDF
  - [x] `tests/fixtures/einvoice/pdf/valid-shillinq-facturx.pdf`, proven to be the generator's output, passes veraPDF in the conformance job
