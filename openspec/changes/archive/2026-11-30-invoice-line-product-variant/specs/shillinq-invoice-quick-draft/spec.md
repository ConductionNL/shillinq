# shillinq-invoice-quick-draft Specification (delta)

## Purpose

A quick-draft invoice line can be picked from the product master, with the
product's variant. Provider side of pipelinq's requirement "A product keeps
attributes and variants with their own code and price" (pipelinq change
specify-capability-rows task 29.1, shillinq matrix row `inv-catalog`).

## ADDED Requirements

### Requirement: REQ-IQD-010: A quick-draft line can be picked from the product master, with its variant

When shillinq's product catalogue (`GET /api/inventory/products`, pipelinq's
product master read only, decision 392) lists products, every quick-draft line
SHALL offer a product picker. Picking a product SHALL fill the line's
description, unit price, VAT rate (when it is 21, 9 or 0) and item code (the
product's code). When the product has active variants with a code, the line
SHALL offer a variant picker; picking a variant SHALL set the item code to the
variant's code and the unit price to the variant's price, or the product's when
the variant has none, and the description SHALL name the variant. Clearing the
variant SHALL go back to the product; clearing the product SHALL unlink the line
and keep what was typed. The draft SHALL store the line's product as
`productId` and its item code as `sellersItemId` (EN 16931 BT-155) on the
`invoiceLines` entry, and a line typed by hand SHALL carry neither. The UBL
invoice SHALL carry a line's item code as `cac:Item/cac:SellersItemIdentification/cbc:ID`.

#### Scenario: A variant picked onto a line sets its code and price

- GIVEN the product master holds Werkshirt (code WS, 20.00) with variants Werkshirt S (WS-S) and XL (WS-XL, 24.50)
- WHEN a bookkeeper picks Werkshirt on a quick-draft line and then the variant XL
- THEN the line reads "Werkshirt, XL" at 24.50 with item code WS-XL
- AND the saved draft's line carries `productId` of Werkshirt and `sellersItemId` WS-XL
- @e2e exclude picker and payload logic; covered by `tests/vitest/invoiceQuickDraftProductVariant.spec.js` and `tests/Unit/Service/Sales/QuickDraftInvoiceLineTest.php` "picked product"

#### Scenario: A variant without its own price takes the product's

- GIVEN variant M (WS-M) of Werkshirt has no price
- WHEN the bookkeeper picks it
- THEN the line's unit price is the product's 20.00
- @e2e exclude price fallback; covered by `tests/vitest/invoiceQuickDraftProductVariant.spec.js` and `tests/Unit/Service/ProductCatalogServiceTest.php::testMasterProductsListTheirSaleableVariants`

#### Scenario: The e-invoice names the item code

- GIVEN an issued invoice whose first line carries item code WS-M
- WHEN its UBL is rendered
- THEN that line's item carries `<cac:SellersItemIdentification><cbc:ID>WS-M</cbc:ID></cac:SellersItemIdentification>` after its name, and the other lines carry none
- @e2e exclude XML rendering; covered by `tests/Unit/Service/EInvoice/ArInvoiceUblMapperTest.php::testALineItemCodeIsTheSellersItemIdentification`
