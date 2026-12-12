---
kind: code
depends_on: []
---

# Proposal: invoice-line-product-variant

## Summary

A quick-draft invoice line can be picked from the product master, and from the
product's variants, so the line carries the variant's own code and price.

## Motivation

pipelinq owns products and variants (decision 392) and its change
`specify-capability-rows` task 29.1 asks that lead, quote and invoice line
pickers choose the variant (requirement "A product keeps attributes and
variants with their own code and price"). Lead and quote lines do since
pipelinq 28-29 Nov 2026; the invoice line, shillinq's, had no product picker at
all. shillinq's matrix row `inv-catalog` records the requirement.

## Affected Projects

- [x] Project: `shillinq`: the catalogue lists each product's saleable
  variants; the quick-draft dialog picks a product and a variant per line; the
  draft line stores the product and the item code (BT-155); the UBL line
  carries the item code.

## Scope

### In Scope

- `ProductCatalogService` lists each master product's active variants with a
  code (name, price with the product's price as fallback, attributes).
- `InvoiceQuickDraftModal`: a Product and a Variant picker per line, shown only
  when the catalogue lists products.
- `QuickDraftInvoiceService` keeps `productId` and `sellersItemId` on the line;
  `ARInvoice.invoiceLines[]` declares both (ARInvoice 0.21.0).
- `ArInvoiceUblMapper` writes `cac:SellersItemIdentification`.

### Out of Scope

- A server-side check that the item code belongs to the product (the dialog
  only offers the product's own variants; a typed line has no code).
- Product pickers on other invoice forms (recurring profiles, webshop orders),
  which carry no product reference yet.

## Board

ShDashboard draws the Create invoice entry point, not the dialog's line layout;
the pickers follow the dialog's existing NcSelect fields.
