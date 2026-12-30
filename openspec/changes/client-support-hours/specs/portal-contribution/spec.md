# Delta for portal-contribution

## ADDED Requirements

### Requirement: A client reads its own support bundles

shillinq's `client` portal contribution MUST offer a read-only, not listable collection `mySupportHours` over `RetainerPool`, holding only pools of kind `periodic` whose `retainerRateUnit` is `hour`. It MUST be scoped like `myStripCards`: the pool's `clientId` is the debtor code of the customer whose `externalReference` is the account's `pipelinq.clientId` claim. Each row MUST carry the hours in the bundle (`includedHours`), the hours used (`usedHours`, the hours of the pool's materialized drawdowns), the hours left (`hoursLeft`, `includedHours` minus `usedHours`), the period (`periodStart`, `periodEnd`) and the `rolloverPolicy`, whose `resetBalance` says unused hours lapse.

@e2e exclude backend portal contribution (no screen of shillinq's own) — covered by PHPUnit; portaliq's overview test covers the screen

#### Scenario: The month's bundle is read

- **GIVEN** Veldhuis Engineering has a support bundle of 8 hours for December 2026, and 3 hours of it are drawn
- **WHEN** the portal reads the `mySupportHours` collection of shillinq's `client` portal contribution
- **THEN** the row carries the hours in the bundle (8), the hours used (3), the hours left (5) and the bundle's last day (2026-12-31)

#### Scenario: Unused hours lapse

- **GIVEN** the bundle's rollover policy resets the balance at the end of the period
- **WHEN** the same collection is read
- **THEN** the row says that unused hours lapse

#### Scenario: A strip card is not a support bundle

- **GIVEN** the client also has a prepaid strip card
- **WHEN** the client reads `mySupportHours` and `myStripCards`
- **THEN** `mySupportHours` lists only the monthly bundle and `myStripCards` lists only the strip card

#### Scenario: Other customers stay out of view

- **GIVEN** another customer's support bundle
- **WHEN** the client reads `mySupportHours`
- **THEN** that bundle is not listed
