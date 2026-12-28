## ADDED Requirements

### Requirement: A new inventory item gets its SKU from its template when it is saved

When an `InventoryItem` is created with a `skuTemplate` and no `sku`, the system SHALL generate the
`sku` from that template with `SkuGenerator` before the item is saved. A `sku` the user typed MUST be
kept. An item without a `skuTemplate` MUST be saved as it is. A `skuTemplate` that names no template
(or one that cannot be read) MUST NOT block the save: the item is saved without a `sku` and a warning
is logged.

#### Scenario: A new product gets its SKU from its template

- **GIVEN** the `RETAIL_APPAREL_TEMPLATE` in `lib/Settings/sku-templates.json`
- **WHEN** an `InventoryItem` is created with `skuTemplate: "RETAIL_APPAREL_TEMPLATE"`, category "Apparel", manufacturer "Nike", size "M", colour "Black" and no SKU
- **THEN** the saved product has the SKU `AP-NK-M-000`

@e2e exclude a pre-save listener with no screen of its own; asserted by phpunit:OCA\Shillinq\Tests\Unit\Listener\InventoryItemSkuListenerTest::testANewItemGetsItsSkuFromItsTemplate

#### Scenario: A SKU the user typed is kept

- **GIVEN** a product created with a template and a SKU filled in
- **WHEN** it is saved
- **THEN** the SKU is the one the user typed

@e2e exclude a pre-save listener with no screen of its own; asserted by phpunit:OCA\Shillinq\Tests\Unit\Listener\InventoryItemSkuListenerTest::testATypedSkuIsKept

#### Scenario: A product without a template is unchanged

- **GIVEN** a product with no `skuTemplate`
- **WHEN** it is saved
- **THEN** nothing is generated and the save behaves as today

@e2e exclude a pre-save listener with no screen of its own; asserted by phpunit:OCA\Shillinq\Tests\Unit\Listener\InventoryItemSkuListenerTest::testAnItemWithoutATemplateIsUnchanged

#### Scenario: An unknown template does not block the save

- **GIVEN** a product whose `skuTemplate` names a template that does not exist
- **WHEN** it is saved
- **THEN** the product is saved without a generated SKU and a warning is logged

@e2e exclude a pre-save listener with no screen of its own; asserted by phpunit:OCA\Shillinq\Tests\Unit\Listener\InventoryItemSkuListenerTest::testAnUnknownTemplateSavesWithoutASkuAndLogsAWarning
