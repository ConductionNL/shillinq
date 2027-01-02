# Proposal: wmo-cost-price-wired

## Why

REQ-WMO-002 asks for the integral cost price of each commercial activity per period, with its six components, the price per unit and the Art. 25i compliance flag (shillinq#4336, source shillinq#1104). The `calculate` transition on the commercial activity already runs `CalculateIntegralCostPriceAction`, which calls `ActivityCostPriceCalculation`, and that class already stores an `IntegralCostPrice` record: it reads the ledger and the task-field realisation and composes the record through `IntegralCostPriceCalculator` and `UnitCostPricing`.

`WmoComplianceCalculator` holds a second copy of the same arithmetic (`integralCostPrice`, `vermogenskosten`, `profitMarkup`, `complianceVerdict`) with no production caller. Two copies of one price can drift apart silently; the spec wants one.

The record also carries Dutch property names (`componenten`, `marge`, `margePercentage`), which the naming rule of 27 Dec 2026 does not allow.

## What changes

- One calculation. The `calculate` transition stays the entry point, and the arithmetic lives in one place. `IntegralCostPriceCalculator` is the one that is wired, works in whole cents and carries the overhead distribution, the capital cost and the monitor method without markup, so it stays; `WmoComplianceCalculator` keeps only what is not a copy (transaction splitting, the cost-coverage ratio, the review interval) and its duplicate cost-price methods are removed, with their tests moved onto the calculator that remains.
- English names. `IntegralCostPrice` writes `components`, `margin` and `marginPercentage`; a repair step moves stored values from the old names, and the schema version goes up.
- The action's `@spec` tags point at `openspec/specs/bookkeeping-market-government-separation/spec.md`.

## Impact

- `lib/Service/PublicSector/ActivityCostPriceCalculation.php`, `lib/Service/IntegralCostPriceCalculator.php`, `lib/Service/UnitCostPricing.php`, `lib/Service/WmoComplianceCalculator.php`, `lib/Lifecycle/Action/CalculateIntegralCostPriceAction.php`
- `lib/Settings/register.d/bookkeeping-market-government-separation.json` (IntegralCostPrice schema, version bump) and its seed
- A repair step for the renamed properties
- Readers of the record: `CommercialActivityCostScan`, `CrossSubsidyDetector`, `IntegralCostPriceLockService`, `ProvisionalCostTotals`, the manifest fragment
