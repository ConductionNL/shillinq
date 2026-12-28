# Change: sku-generated-on-save

## Why

`SkuGenerator` and `lib/Settings/sku-templates.json` exist and are unit-tested, but nothing in
`lib/` calls the generator, so a template never produces a SKU (REQ-SKU-002 reads "the system
SHALL support declarative SKU generation" and nothing does it). A retailer still types every
product code by hand.

## What changes

- shillinq declares an `InventoryItem` schema in `lib/Settings/register.d/inventory-item-sku-on-save.json`
  with `sku`, `skuTemplate`, `category`, `manufacturer`, `size` and `color`, plus the two barcode
  fields REQ-SKU-006 names. This is the decision on ConductionNL/shillinq#4321 (option a): the
  products live in pipelinq, but the SKU templates and the generator live here, so the item the
  templates read is declared here.
- `InventoryItemSkuListener` hears OpenRegister's `ObjectCreatingEvent` for `InventoryItem`. When the
  new item names a `skuTemplate` and has no `sku`, it asks `SkuGenerator` for the SKU and adds it
  to the save through `setModifiedData`.
- A SKU the user typed is kept, an item without a template is untouched, and an unknown template
  never blocks the save: the item is saved without a SKU and a warning is logged.
- The register fragment is new, so `<version>` in `appinfo/info.xml` moves and the register version
  lock is re-recorded.

## Out of scope

- Generating a SKU on update. Only a new item gets one, so editing an item never silently rewrites a code
  that labels or barcodes may already carry.
- A pipelinq `Product` listener. pipelinq owns that schema.
