# Tasks: invoice-line-product-variant

## 1. Catalogue

- [x] 1.1 `ProductCatalogService::mapMasterProduct()` lists `variants`: each active variant with a code, its name (the code when it has none), its price or the product's, and its attributes (REQ-IQD-010). Verify: PHPUnit `ProductCatalogServiceTest::testMasterProductsListTheirSaleableVariants`; golden `ProductCatalogGoldenTest` updated.

## 2. Quick draft

- [x] 2.1 Product and Variant pickers per line in `InvoiceQuickDraftModal`, filled through `productOptions`, `variantOptions`, `applyProductToLine` and `applyVariantToLine` in `invoiceQuickDraft.js`; `buildQuickDraftRequest` sends `productId` and `sellersItemId` when set (REQ-IQD-010). Verify: Vitest `tests/vitest/invoiceQuickDraftProductVariant.spec.js`.
- [x] 2.2 `QuickDraftInvoiceService` keeps `productId` and `sellersItemId` on the built line; `invoice-line-product-variant.json` declares both on `ARInvoice.invoiceLines[]`, ARInvoice 0.21.0 (REQ-IQD-007 stays: only declared fields). Verify: PHPUnit `QuickDraftInvoiceLineTest` "picked product", "blank product fields"; fragment tests and the register version lock moved.
- [x] 2.3 Strings "Pick a product (optional)", "Pick a variant", "Item code" and the two field descriptions in en and nl.

## 3. E-invoice

- [x] 3.1 `ArInvoiceUblMapper` writes the line's item code as `cac:SellersItemIdentification` after `cbc:Name` (REQ-IQD-010). Verify: PHPUnit `ArInvoiceUblMapperTest::testALineItemCodeIsTheSellersItemIdentification`.
