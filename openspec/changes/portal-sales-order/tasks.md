# Tasks: portal sales order

- [x] 1. Lifecycle: state `requested`, transitions `confirmRequest` and `declineRequest` on SalesOrder (REQ-PSO-002), with a register test.
- [ ] 2. Fragment: `origin` and `purchaseNumber` on SalesOrder.
- [ ] 3. Service: find the customer by `externalReference`, price the lines from products and price lists, save the requested order (REQ-PSO-001), with unit tests.
- [ ] 4. Controller and route `POST /api/portal/orders`, verified client assertion, with unit tests.
- [ ] 5. Contribution: action `create-order` and the client's orders collection (REQ-PSO-003), with a test.
- [ ] 6. Comment on portaliq client-plan-order once merged; drop each `@e2e exclude` as its test lands.
