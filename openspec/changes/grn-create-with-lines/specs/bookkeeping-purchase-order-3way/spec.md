# bookkeeping-purchase-order-3way (delta)

## ADDED Requirements

### Requirement: A goods receipt note and its lines are created in one request

`POST /api/goods-receipt-notes` with `lines` SHALL store the note and every line with a quantity received above 0 on it, all or nothing, and the answer SHALL carry the note id and the stored lines. A refused line SHALL store nothing and the refusal SHALL name its row and reason. A request without `lines` SHALL create the note only.

#### Scenario: A note and its lines are created together
- **GIVEN** open purchase orders and a payload with `poIds` and `lines`
- **WHEN** `POST /apps/shillinq/api/goods-receipt-notes` is called
- **THEN** the note is created and each line with a quantity received above 0 is stored on it
- **AND** the answer carries the note id
@e2e exclude covered by tests/Unit/Service/GoodsReceiptNoteServiceTest.php::testCreateGrnWithLinesStoresTheNoteAndEveryReceivedLine and tests/Unit/Controller/GoodsReceiptNoteControllerTest.php::testCreateWithLinesStoresThemTogether (phpunit): an API-only change, the form page is #5508.

#### Scenario: A failing line stores nothing
- **GIVEN** a payload where one line fails validation
- **WHEN** the request is sent
- **THEN** nothing is stored
- **AND** the answer names the failing line by row number and reason
@e2e exclude covered by tests/Unit/Service/GoodsReceiptNoteServiceTest.php::testCreateGrnWithLinesStoresNothingWhenALineIsRefused and tests/Unit/Controller/GoodsReceiptNoteControllerTest.php::testCreateWithARefusedLineNamesTheRow (phpunit): an API-only change.

#### Scenario: A payload without lines creates the note only
- **GIVEN** a payload without `lines`
- **WHEN** the request is sent
- **THEN** the endpoint behaves as before and only the note is created
@e2e exclude covered by tests/Unit/Controller/GoodsReceiptNoteControllerTest.php::testCreateValidReturns201 (phpunit): an API-only change.
