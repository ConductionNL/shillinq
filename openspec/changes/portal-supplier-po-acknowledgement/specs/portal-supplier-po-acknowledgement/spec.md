## ADDED Requirements

### Requirement: REQ-SPOA-001 A supplier acknowledges an issued purchase order

A signed-in portal subject of audience `supplier` whose `supplierId` claim matches the `supplierId` of a `PurchaseOrder` in state `sent` SHALL be able to acknowledge it. The order SHALL record `acknowledgedAt` and `acknowledgedBySupplierId`, SHALL stay in state `sent`, and the buyer's purchase order detail SHALL show the acknowledgement. The supplier is always the verified claim, never a request field.

#### Scenario: The supplier acknowledges an issued order
@e2e exclude the row action is drawn by portaliq's portal shell and the receiver it calls has no screen of its own in shillinq; asserted by tests/Unit/Service/PurchaseOrderAcknowledgementServiceTest.php::testTheSupplierAcknowledgesItsIssuedOrder and tests/Unit/Controller/PortalPurchaseOrderAcknowledgeControllerTest.php::testAnAcknowledgementIsPassedOnAndAnswered (phpunit)

- GIVEN a signed-in portal subject whose `supplierId` claim matches a `PurchaseOrder` in state `sent`
- WHEN they choose acknowledge on that order
- THEN the order records the acknowledgement and when it came in, and the buyer sees it on the order

### Requirement: REQ-SPOA-002 An order of another supplier cannot be acknowledged

The receiver SHALL answer 403 and change nothing when the subject is not a supplier, carries no `supplierId` claim, or names an order whose `supplierId` differs. An order that does not exist SHALL answer the same as another supplier's order. A missing or invalid assertion SHALL answer 401.

#### Scenario: An order of another supplier cannot be acknowledged
@e2e exclude a refusal of the portal receiver, an API call with no screen; asserted by tests/Unit/Service/PurchaseOrderAcknowledgementServiceTest.php::testAnOrderOfAnotherSupplierIsForbiddenAndNothingChanges and ::testASubjectThatIsNotASupplierOrCarriesNoSupplierIsForbidden (phpunit)

- GIVEN a portal subject whose `supplierId` does not match the order
- WHEN they send the acknowledge action for it
- THEN the receiver refuses with 403 and nothing changes

### Requirement: REQ-SPOA-003 Only an issued, unacknowledged order can be acknowledged

The `acknowledge` transition SHALL be refused, with a message, for an order that is not in state `sent` or already carries `acknowledgedAt`. The receiver SHALL answer 409 with that message and change nothing.

#### Scenario: Only an issued order can be acknowledged
@e2e exclude a refusal of the lifecycle rule and the portal receiver, with no screen of its own; asserted by tests/Unit/Service/PurchaseOrderAcknowledgementServiceTest.php::testAnOrderThatIsNotIssuedOrAlreadyAcknowledgedIsRefused, tests/Unit/Lifecycle/PurchaseOrderAcknowledgementLifecycleTest.php::testTheRuleRefusesAnAcknowledgedOrderAndOneThatIsNotIssued and tests/Unit/Controller/PortalPurchaseOrderAcknowledgeControllerTest.php::testARefusedOrderIsAConflictWithAMessage (phpunit)

- GIVEN an order that is not in state `sent`, or already carries `acknowledgedAt`
- WHEN the action is sent
- THEN it is refused with a clear message and nothing changes
