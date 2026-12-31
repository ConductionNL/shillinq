## MODIFIED Requirements

### Requirement: A cost price is calculated from the books (REQ-WMO-013)

The `calculate` transition on a commercial activity SHALL compute its integral cost price for a period in one place, and SHALL store the six components, the price per unit, the margin and the compliance flag on an `IntegralCostPrice` record under English property names.

#### Scenario: A period's cost price is calculated

- GIVEN a commercial activity with general ledger transactions and an overhead distribution rule for a period
- WHEN the period's cost price is calculated
- THEN an `IntegralCostPrice` record holds the six components under `components`, the price per unit, `margin`, `marginPercentage` and the compliance flag, all computed by the one cost-price calculator

#### Scenario: Stored records keep their values under the English names

- GIVEN an `IntegralCostPrice` record stored with `componenten`, `marge` and `margePercentage`
- WHEN the repair step runs
- THEN the record holds the same values under `components`, `margin` and `marginPercentage`, and the old names are gone
