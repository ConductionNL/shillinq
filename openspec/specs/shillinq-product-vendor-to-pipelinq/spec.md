---
status: done
---

# shillinq-product-vendor-to-pipelinq Specification

## Purpose
Moves product and vendor master-data ownership out of shillinq to pipelinq, rewiring inventory records to reference products by a `productId` resolved through the integration registry and demoting VendorMaster to a financial profile keyed by the Nextcloud contact UID. shillinq retains only locally-authored financial and stock data (unit cost, valuation, payment terms, credit limits) as authoritative, treats product and vendor identity fields as non-authoritative read caches with a safe offline fallback, and provides an idempotent, fail-closed migration of existing data to pipelinq with no data loss.
## Requirements
### Requirement: REQ-SPVP-001 — The system SHALL reference a product by `productId` resolved from pipelinq, not by an embedded product definition

Every shillinq inventory register that today references a product by `productSku` (FK to the local `Product.sku`) MUST instead carry a `productId` FK that resolves the **canonical product definition** from pipelinq via the
ADR-019 integration registry. shillinq MUST NOT author or own product
definition fields (name, SKU, category, pricing, attributes); any such fields
retained on a stock record are denormalised **read caches** refreshed from
pipelinq and explicitly non-authoritative.

#### Scenario: Stock record references a pipelinq product by id
@e2e exclude covered by tests/Unit/Settings/ProductReferenceToPipelinqTest.php::testAStockRowReferencesAPipelinqProductById (phpunit: InventoryStock requires a string productId that points into the pipelinq register and authors no product name, SKU or price)

- **GIVEN** the pipelinq `Product` master owns a product with id `prod-abc`
- **WHEN** a shillinq `InventoryStock` row is created for that product at
  location `WH-AMS-001`
- **THEN** the row MUST persist `productId = prod-abc` (not a writable product
  definition), and the product name/SKU/price shown in the UI MUST be resolved
  from pipelinq over the integration registry

#### Scenario: shillinq cannot create a product definition
@e2e exclude covered in part by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testTheMergedRegisterDeclaresNoProductSchemas (phpunit: the merged register has no Product or ProductAttribute schema to author into); that a user is directed to the pipelinq product master is not asserted


- **GIVEN** the `Product` and `ProductAttribute` registers have been removed
  from shillinq per REQ-SPVP-004
- **WHEN** a user attempts to author a new product definition in shillinq
- **THEN** no shillinq surface MUST accept it; the user MUST be directed to the
  pipelinq product master

### Requirement: REQ-SPVP-002 — The system SHALL rewire `InventoryStock` from `productSku` to `productId`, including its uniqueness key and relation

The `inventory-stock-tracking.json` `InventoryStock` schema MUST replace the
required `productSku` property with a required `productId`, drop the
`x-openregister-relations.product` relation (replaced by an integration-registry
reference to pipelinq), and change `x-openregister-unique` from
`[productSku, locationCode, administrationId]` to
`[productId, locationCode, administrationId]`. The four quantity states
(`quantityOnHand`, `quantityReserved`, `quantityInTransit`, computed
`quantityAvailable`), `unitCost`, the reservation guard
(`StockReservationGuard`), the `status` mirror and `administrationId`
multi-tenant scope are UNCHANGED.

#### Scenario: Uniqueness now keyed by productId
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testInventoryStockIsUniquePerProductIdLocationAndAdministration (phpunit)

- **GIVEN** two stock rows for the same `productId` and `locationCode` within
  one `administrationId`
- **WHEN** the second row is created
- **THEN** OpenRegister MUST reject it on the
  `[productId, locationCode, administrationId]` unique constraint

#### Scenario: Reservation guard still enforced after rewire
@e2e exclude covered by tests/Unit/Lifecycle/StockReservationGuardInventoryStockTest.php::testRewiredRowReferencingAPipelinqProductIsStillRefused (phpunit)

- **GIVEN** an `InventoryStock` row with `quantityOnHand = 10`
- **WHEN** an update sets `quantityReserved = 12`
- **THEN** `StockReservationGuard::checkReservationDoesNotExceedOnHand` MUST
  still refuse it (the rewire changes only the product reference, not stock
  logic)

### Requirement: REQ-SPVP-003 — The system SHALL rewire every other inventory fragment's product reference to `productId` and remove the barcode-sku additive `Product` properties

`20-inventory-barcode-sku.json` (`Barcode`), `inventory-lot-batch-expiry.json`, `inventory-stock-movement-ledger.json`, `inventory-valuation-fifo-avg.json`, `inventory-cogs-posting.json`, `inventory-cycle-count.json` and `inventory-mobile-scanner.json` MUST reference the product by `productId` instead of `productSku`/the local `Product` relation. The additive
`Product.{skuTemplate, defaultBarcode, barcodeFormat}` properties declared in
`20-inventory-barcode-sku.json` MUST be **removed**, since they extend a
`Product` schema that no longer lives in shillinq. FIFO/AVG `unitCost`, COGS GL
posting and the movement ledger logic are otherwise UNCHANGED.

#### Scenario: Barcode resolves to a pipelinq product
@e2e exclude covered by tests/Unit/Settings/ProductReferenceToPipelinqTest.php::testABarcodeResolvesToAPipelinqProductId (phpunit: Barcode requires a productId that points into the pipelinq register and the register has no local Product schema)

- **GIVEN** a `Barcode` record for EAN `5410317126589`
- **WHEN** it is scanned at the warehouse
- **THEN** it MUST resolve to a `productId` that the integration registry maps
  to the pipelinq product definition — not to a local shillinq `Product` row

#### Scenario: COGS posting unaffected by the reference change
@e2e exclude covered in part by tests/Unit/Service/CogsPostingFlowTest.php::testPostedPayloadsAndPendingCleared (phpunit: a stock issue posts its COGS entry and clears the pending flag); the 3 x 1899.00 figure and the key by `productId` are not asserted


- **GIVEN** a stock issue of 3 units at `unitCost = 1899.00`
- **WHEN** the COGS GL entry is posted
- **THEN** it MUST post `3 × 1899.00` from the local `unitCost` (valuation
  stays in shillinq), keyed by the line's `productId`
@e2e exclude partly covered by tests/Unit/Service/CogsPosterServiceTest.php::testBalancedTransactionWhenAccountsConfigured (phpunit: a stock issue of 5 units whose local valuation costs 5 × 89.00 posts a balanced entry, debit COGS and credit inventory of 445.00, keyed by the valuation's `productId`). Not asserted: the 3 × 1899.00 figures, nor that the cost is read from the local `unitCost`.

### Requirement: REQ-SPVP-004 — The system SHALL remove the `Product` and `ProductAttribute` registers and their nav from shillinq

The `Product` register (slug `Product`) and the `ProductAttribute` register (slug `ProductAttribute`) MUST be removed from `lib/Settings/shillinq_register.json`, and the `product-attributes-*.json`
seeds plus their seeding in `InitializeSettings.php` / `SettingsService.php`
MUST stop running in shillinq. The `Products` and `ProductAttributes` nav
entries MUST be removed from the active menu; their page ids MUST be added to
`src/menu-layout.json` `removals` so the routes stay deep-linkable (the
established pattern) and, where applicable, redirect to the pipelinq product
master.

#### Scenario: Product registers no longer present in shillinq
@e2e exclude covered by tests/Unit/Scenario/SchemaShapeScenariosTest.php::testTheMergedRegisterDeclaresNoProductSchemas (phpunit)

- **GIVEN** shillinq settings have been re-applied after this change
- **WHEN** the OpenRegister schema list is inspected for register `shillinq`
- **THEN** no `Product` or `ProductAttribute` schema MUST be present

#### Scenario: Products stay reachable as a catalogue read through an endpoint

The `Products` leaf was not retired: it became a read-only catalogue of the products pipelinq
owns (inventory-product-catalog), so the route still resolves.

- **GIVEN** the Inventory menu
- **WHEN** a user opens Products at `/inventory/products`
- **THEN** the page `ProductCatalog` MUST read its rows from `/apps/shillinq/api/inventory/products` and MUST NOT be bound to a shillinq register schema
@e2e exclude covered by tests/Unit/Scenario/AccountsPayableConsolidationScenariosTest.php::testTheProductCataloguePageReadsProductsThroughAnEndpoint (phpunit): it reads the page from src/manifest.d/inventory-product-catalog.json.

### Requirement: REQ-SPVP-005 — The system SHALL demote `VendorMaster` to a `VendorFinancialProfile` keyed by `contactsUid`

The `VendorMaster` schema (slug `VendorMaster`) MUST be renamed to
`VendorFinancialProfile` and MUST add a required `contactsUid` FK (the NC
addressbook UID, identical to the pipelinq `Supplier` join key). It MUST KEEP
the financial fields authored locally — `paymentTermDays`, `iban`, `bic`,
`defaultExpenseAccountNumber`, `dunningPolicyId`, `administrationId`, and the
`lifecycleState` machine (active / blocked / archived) — and MUST ADD
`creditLimit` and a derived `apBalance`. It MUST demote the identity fields
(`name`, `tradingName`, `kvkNumber`, `btwNumber`, `address`, `email`, `phone`)
to **nullable denormalised read caches** resolved from the NC Contact /
pipelinq `Supplier`; shillinq MUST NOT author vendor identity master data.

#### Scenario: The payee links its contact by reference and keeps the financial fields

The merged register carries this requirement on `Payee` (accounts-payable-consolidation), not on a
`VendorFinancialProfile` keyed by `contactsUid`.

- **GIVEN** a payee whose contact is NC Contact `uid-acme`
- **WHEN** its record is loaded
- **THEN** `contactRef` MUST hold the reference to the contact (a nullable string; there is no `contactsUid`)
- **AND** `paymentTermDays`, `bankAccount`, `creditLimit`, `apBalance`, `paymentBlocked` and `dunningPolicyRef` MUST be fields of the payee, with the lifecycle states active, blocked and archived
@e2e exclude covered by tests/Unit/Scenario/AccountsPayableConsolidationScenariosTest.php::testPayeeKeepsTheFinancialFieldsAndLinksItsContactByReference (phpunit): it reads the Payee schema of the merged register. The identity fields (`name`, `kvkNumber`, `address`) are still authored on the payee; they are not read caches.

#### Scenario: A payee with a payment block is left out of a payment run

- **GIVEN** a payee with `paymentBlocked` set, by a user with a reason
- **WHEN** a payment run is proposed or exported for an invoice of that payee
- **THEN** the run MUST name the payee's invoice as blocked, as banking-payment-run REQ-BPR-004 says
@e2e exclude covered by tests/Unit/PaymentRun/PaymentBlockCheckerTest.php::testAnInvoiceOfABlockedPayeeIsNamed (phpunit). Not built: refusing to post a supplier invoice of a blocked payee. `OpenBalanceGuard::vendorNotBlocked` still reads the retired `VendorMaster` schema and no register entry calls it (story shillinq#4737).

### Requirement: REQ-SPVP-006 — The system SHALL turn the `Vendors` page into a financial-profile view, not a master-data editor

The `Vendors` page (`src/manifest.json`, route `/bookkeeping/vendors`, bound to the renamed schema) MUST be retitled to "Vendor financial profile", MUST remove the create/edit-**identity** affordance (vendor identity is created as an NC
Contact / pipelinq `Supplier`), and MUST allow editing only the financial
fields. It MUST stay routable under `Purchasing` in `src/menu-layout.json`.

#### Scenario: The Payees page lists the Payee schema

The vendor page of this requirement is the Payees page of accounts-payable-consolidation. It edits
the payee as a whole; identity fields are not read-only there.

- **GIVEN** the Bookkeeping menu
- **WHEN** an operator opens Payees at `/bookkeeping/payees`
- **THEN** the page MUST list the `Payee` schema of the shillinq register
@e2e exclude covered by tests/Unit/Scenario/AccountsPayableConsolidationScenariosTest.php::testThePayeesPageIsBoundToThePayeeSchema (phpunit): it reads the page from src/manifest.d/bookkeeping-accounts-payable-core.json.

### Requirement: REQ-SPVP-007 — The system SHALL keep SupplierInvoices, AP and 3-way-match working against the financial profile + `productId`

AP (`bookkeeping-accounts-payable-core`), purchase orders / goods receipts and 3-way-match (`bookkeeping-purchase-order-3way-*`) MUST continue to function by referencing the vendor through `contactsUid` (the `VendorFinancialProfile` /
`Payee`) and products through `productId`. No AP or matching capability is
removed by this change.

#### Scenario: The 3-way match pairs lines on the product code, then the line number

The engine matches per invoice line, not on a vendor key: it pairs the line with a purchase order
line by product code, falls back to the line number when a code is absent, and finds the goods
receipt line through the purchase order line.

- **GIVEN** a purchase order, goods receipt and supplier invoice whose lines carry the same product code
- **WHEN** the 3-way match runs
- **THEN** each invoice line MUST be paired with the purchase order line of its product code (the line number only when a code is absent) and with that line's receipt, and an exact match MUST be approved
@e2e exclude covered by tests/Unit/Service/ThreeWayMatchingEngineTest.php::testMatchLineItemsPairsOnProductCodeThenLineNumber and ::testEvaluateMatchAutoApprovesExactMatch (phpunit). The engine does not read a vendor or payee reference: the match is per line.

### Requirement: REQ-SPVP-008 — The system SHALL resolve product and supplier master data via the ADR-019 integration registry with a safe offline fallback

shillinq MUST resolve `productId` → product definition and `contactsUid` →
pipelinq `Supplier` exclusively through the ADR-019 `shillinq → pipelinq`
integration entry — never a hard-coded HTTP endpoint. When the registry or
pipelinq is unavailable, shillinq MUST render the local denormalised cache,
flag it stale, and MUST NOT block stock-keeping or GL posting (which use the
local `productId` + `unitCost`).

#### Scenario: Registry unavailable does not halt stock posting
@e2e exclude no test: nothing simulates an unreachable pipelinq registry during a stock movement, and no stale-cache indicator on the product name is asserted


- **GIVEN** pipelinq is unreachable through the integration registry
- **WHEN** a stock movement and its COGS GL entry are posted
- **THEN** the postings MUST succeed using the local `productId` and
  `unitCost`, and the product name MUST render from the stale local cache with
  a staleness indicator
@e2e exclude covered by tests/Unit/Service/CogsPosterServiceTest.php::testPostingNeedsNoRegistryAndSucceedsFromLocalData (phpunit: the poster takes no registry and posts a balanced entry from the move and the local valuation) and tests/Unit/Service/ProductCatalogServiceTest.php::testAMasterThatThrowsFallsThroughInsteadOfFailing (phpunit: a failing master falls back to the local cache, flagged non-authoritative)

### Requirement: REQ-SPVP-009 — The system SHALL migrate existing Product/Vendor data to pipelinq with no data loss

A `lib/Repair/MigrateProductVendorMasterToPipelinq.php` step (ADR-022 OR data-migration, idempotent, fail-closed) MUST export every shillinq `Product` (including the barcode array and the `skuTemplate`/`defaultBarcode`/
`barcodeFormat` additives) and every `ProductAttribute` + seed to the pipelinq
ingest, capture the returned `sku → productId` map, rewire every shillinq
stock/PO/AP object to that `productId`, and — for each `VendorMaster` — resolve
or create an NC Contact (matching KvK → BTW → name+IBAN, never auto-merging on
name alone), export identity + commercial fields to the pipelinq `Supplier`,
and rewrite the local record as `VendorFinancialProfile` keyed by the resulting
`contactsUid`. The step MUST verify counts-in equal counts-out and MUST abort
leaving shillinq state untouched on any mismatch (no partial move).

#### Scenario: Products and vendors migrate without loss
@e2e exclude covered in part by tests/Unit/Repair/MigrateProductVendorMasterToPipelinqExportTest.php::testProductsAreExportedWithTheirSkuMap (phpunit: the step exports every product, attribute and vendor with the sku to product id map and marks itself completed); the counts in pipelinq and the resolved `productId` on every stock record happen in pipelinq's ingest and are not asserted here


- **GIVEN** shillinq holds N `Product` objects and M `VendorMaster` objects
- **WHEN** the migration step runs against a live `pipelinq-product-vendor-master`
- **THEN** pipelinq MUST hold N products and M suppliers, every shillinq stock
  record MUST carry a resolved `productId`, every vendor MUST have a
  `VendorFinancialProfile` keyed by a valid `contactsUid`, and no source
  object MUST be deleted before its pipelinq counterpart is confirmed

#### Scenario: Mismatch aborts the migration
@e2e exclude covered in part by tests/Unit/Repair/MigrateProductVendorMasterToPipelinqExportTest.php::testAnUnencodableExportAborts (phpunit: an export that cannot be written aborts and is not marked completed); the comparison of exported and ingested counts is pipelinq's side and is not asserted here


- **GIVEN** the pipelinq ingest returns fewer products than were exported
- **WHEN** the migration step compares counts
- **THEN** it MUST abort, leave the shillinq `Product`/`VendorMaster` registers
  untouched, and report the discrepancy rather than perform a partial move

