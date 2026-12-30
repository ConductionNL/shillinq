## MODIFIED Requirements

### Requirement: REQ-IFRS15-005 — Over-time performance obligations MUST support input methods (cost-to-cost, labour-hours, machine-hours) and output methods (units delivered, milestones, time-elapsed)
The revised gross margin is margin on revenue, `(allocated price - revised total estimated cost) / allocated price`.

#### Scenario: Cost-to-cost input method with revised estimate
- **GIVEN** a performance obligation with an allocated price of EUR 1M, an original estimated total cost of EUR 800K, and at month 6 actual cost of EUR 480K with a revised total estimate of EUR 900K
- **WHEN** period-end cut-off runs
- **THEN** the revised gross margin is 10%, against an original 20%, and an alert for the onerous-contract test is raised
