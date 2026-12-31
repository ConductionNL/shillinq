# Proposal: package-catalogue-plans

## Why

Ruben decided on 26 Dec 2026 (portaliq#5101, Q1) that shillinq owns the package catalogue. The boards commonground/Plans, Start and PtOrder show packages, a price per user, options with their price and a yearly price. Shillinq has no product or price-list schema today, so the portal has nothing to read and the order page cannot show a real price.

## What changes

- **Catalogue products.** A new `CatalogueProduct` schema: a name, a kind (`plan` for a package, `option` for an extra), a unit (`per-user` or `flat`), a price per month and per year in cents, a public flag, a validity window and the features a package includes.
- **Served to the portal as `plans`.** The portal contribution provider answers `getPublicIndex` with one item of type `plans` per public product that is valid today, and declares the kind in `getPublicIndexKinds`. Portaliq reads these through `PublicIndexItems` and `PublicIndexKinds`.
- **Honest absence.** When the products cannot be read, shillinq answers an empty list and logs why, so the portal says prices cannot be shown.

## Out of scope

- The sales order created from a portal account (Q4): shillinq#4220.
- The calculator, the request and the order page in portaliq: portaliq#5101 and portaliq#5271.

## Impact

- New register fragment `lib/Settings/register.d/package-catalogue-plans.json`; the register declaration lists the new schema.
- New generic class `lib/Portal/PublicPlans.php`, the projection from product rows to `plans` items.
- `PortalContributionProvider` gains `getPublicIndex` and `getPublicIndexKinds`.
