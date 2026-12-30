## Tasks

- [x] Add `acknowledgedAt` and `acknowledgedBySupplierId` to `PurchaseOrder` and an `acknowledge` self-transition from `sent` to `sent` that stamps them, refused when `acknowledgedAt` is already set, with the version bump
- [x] The buyer's purchase order detail shows the acknowledgement (manifest config)
- [x] Declare an `acknowledge` endpoint action as a row action on the supplier's purchase orders in `PortalContributionProvider`
- [x] A receiver that verifies portaliq's `X-Portal-Subject` assertion, as `PortalPaymentInitiationController` does, and applies the transition
- [x] Tests for the three scenarios
