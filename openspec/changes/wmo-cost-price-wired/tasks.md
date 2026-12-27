# Tasks: wmo-cost-price-wired

- [ ] Entry point: the existing `calculate` lifecycle transition in `lib/Settings/register.d/public-sector-task-field-allocation.json` runs `CalculateIntegralCostPriceAction`, which calls `ActivityCostPriceCalculationInterface`. No new controller, job or action
- [ ] `ActivityCostPriceCalculation` computes the six components, the price per unit and the compliance flag through one calculator and stores them on the `IntegralCostPrice` record
- [ ] Remove the duplicate arithmetic, and repoint the action's `@spec` tags to `openspec/specs/bookkeeping-market-government-separation/spec.md`
- [ ] Rename `componenten` to `components`, `marge` to `margin`, `margePercentage` to `marginPercentage`, with a repair step that moves stored values, and bump the schema version
- [ ] Unit test that runs the action with a fixture activity and asserts the six components and the flag
