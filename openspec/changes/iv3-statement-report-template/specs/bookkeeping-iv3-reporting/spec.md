## MODIFIED Requirements

### Requirement: The IV3 statement is computed by the report engine

The figures of the IV3 statement SHALL come from the report template `statement-iv3-statement`: expenses (debit) and revenue (credit) per task field of the line's account and per side, for one administration and one period, without elimination lines. Lines whose account carries no task field SHALL count under `unknown`.

#### Scenario: The template gives the same figures

- **GIVEN** a fixture of ledger lines and accounts and the figures the Iv3 report generator produced for it
- **WHEN** the template `statement-iv3-statement` renders for the same administration and period
- **THEN** every expenses and revenue figure equals the generator's, and the change names each deliberate difference (no saldo column, `unknown` for `0.0`)
