# Design: facturx-pdfa3-invoice

## Decisions

- **D1, no PDF library.** The hybrid writer already writes PDF by hand, and a
  PDF/A-3 library would add a large composer dependency for one page. The
  writer emits exactly the objects ISO 19005-3 level B asks for, and veraPDF in
  the conformance job is the check that it does.
- **D2, a Windows-1252 subset of DejaVu Sans.** PDF/A asks for every font to be
  embedded. DejaVu Sans is free to redistribute and modify (Bitstream Vera
  licence, DejaVu changes in the public domain). Cut down to the 218 characters
  of Windows-1252 it is 28 KB, so each invoice PDF is about 40 KB. A simple
  TrueType font with `WinAnsiEncoding` needs no CIDFont or ToUnicode map; the
  text is encoded with `PdfA3Writer::encodeText()`.
- **D3, a generated sRGB profile.** The output intent's ICC profile is the sRGB
  profile LittleCMS builds (588 bytes), written by the build script, so no
  third-party profile file is redistributed.
- **D4, `Alternative`.** Factur-X 1.0 asks for `AFRelationship=Alternative` for
  the EN 16931 profile, the same relationship the UBL hybrid uses.
- **D5, one decision point.** `InvoiceXmlProfile` already owns the profile
  setting, so it also picks the PDF. The mail and dunning services take it as an
  optional dependency; without it they keep writing the UBL hybrid.
