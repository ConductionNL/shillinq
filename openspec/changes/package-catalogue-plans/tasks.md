# Tasks: package catalogue plans

- [x] 1. `CatalogueProduct` schema in a register.d fragment, listed in the register declaration (REQ-PCP-001).
- [x] 2. `PublicPlans`: the projection from product rows to `plans` items, public flag and validity window applied, prices in cents (REQ-PCP-001).
- [x] 3. `getPublicIndex` and `getPublicIndexKinds` on `PortalContributionProvider`, reading the products through OpenRegister, empty and logged on a read failure (REQ-PCP-002, REQ-PCP-003).
- [x] 4. PHPUnit tests for the projection and for the provider answer.
- [ ] 5. Comment on portaliq#5101 once merged.
