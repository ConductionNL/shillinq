# Remove the budget mapping alias page and the contract spend placeholder

`BudgetMappingDetail` (`/budget-mappings/by-programme/:id`) was an alias of
`BudgetBBVMappingDetail` kept for the programme drill-through. The drill-through now
opens `BudgetBBVMappingDetail` by its own route name, and the alias page and registry
entry are removed.

`ContractSpendDashboard` (`/contracts/spend`) was a placeholder with no component that
only showed an empty state, with a menu entry pointing at it. Page and menu entry are
removed until the chained specs land; it returns then as a dashboard page over the
aggregations.

Story: ConductionNL/shillinq#5015.
