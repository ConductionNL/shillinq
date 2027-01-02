---
kind: code
---

# Proposal: facturx-cii-invoice-output

## Why

Sellers with customers in Germany and France are asked for Factur-X or ZUGFeRD
invoices. Both use the UN/CEFACT Cross Industry Invoice (CII) syntax, while
shillinq only wrote NLCIUS UBL. REQ-EINV-008 recorded this gap and said a CII
generator would come behind a profile setting, with a real validator in the
loop. The validator arrived with shillinq#4347 (the E-invoicing conformance
job). This change ships the generator. Story: shillinq#4348.

## What changes

- A new `ArInvoiceCiiMapper` renders an issued `ARInvoice` as CII in the
  Factur-X EN 16931 profile (`urn:cen.eu:en16931:2017`). It reads the same
  fields as `ArInvoiceUblMapper`, so both syntaxes describe one invoice the same way.
- A new `InvoiceXmlProfile` reads the app setting `einvoice_xml_profile`:
  `facturx-en16931-cii` picks CII; anything else, the default included, keeps
  NLCIUS UBL.
- The invoice XML file stored beside a sent invoice (`InvoiceUblFile`) follows
  that setting.
- Two fixtures produced by the generator join the conformance job, and a unit
  test asserts the generator's output is byte for byte those fixtures, so the
  job validates exactly what shillinq writes.

## Out of scope

- Peppol transmission: Peppol BIS Billing 3.0 is UBL, so it keeps sending UBL.
- Embedding CII in the PDF as `factur-x.xml`: that needs a PDF/A-3 document
  (ICC output intent, embedded fonts) the PDF writer cannot produce yet. The
  hybrid PDF keeps its `ubl-invoice.xml` attachment.
- A settings page control: the setting is an app config value
  (`occ config:app:set shillinq einvoice_xml_profile --value=facturx-en16931-cii`).

## Affected projects

- [x] `shillinq`: `lib/Service/EInvoice/`, the conformance fixtures, REQ-EINV-008.
