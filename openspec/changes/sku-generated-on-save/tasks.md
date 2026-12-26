# Tasks: sku-generated-on-save

- [x] Write `openspec/changes/sku-generated-on-save/` (proposal, spec delta, tasks, plan.json)
- [x] Declare the `InventoryItem` schema in a register.d fragment and list it in the register declaration
- [x] Call `SkuGenerator::generate()` when an `InventoryItem` with a `skuTemplate` and no SKU is created (`InventoryItemSkuListener`, registered on `ObjectCreatingEvent`)
- [x] Unit tests for the four scenarios
- [x] Move `<version>` in `appinfo/info.xml` and re-record `tests/fixtures/register-versions.lock.json`
