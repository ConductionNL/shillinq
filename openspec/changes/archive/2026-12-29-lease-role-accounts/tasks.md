# Tasks

- [x] Add right-of-use accounts (vehicles, real estate, IT, other), lease liability current and noncurrent, a restoration obligation and a lease-modification result account to the chart seeds `rgs-3.5-mkb.json` and `rgs-3.5-zzp.json`, each marked with its `postingRole`, and mark the retained-earnings account as `opening-retained-earnings`
- [x] Add the lease roles and the retained-earnings role to `ChartRoleAccounts::DEFAULTS` and `CONFIG_KEYS`
- [x] A resolver from a lease journal line's subtype to the account, per administration (`LeaseLineAccounts`)
- [x] Unit tests
