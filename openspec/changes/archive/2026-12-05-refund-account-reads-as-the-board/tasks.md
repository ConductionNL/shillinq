# Tasks: refund-account-reads-as-the-board

- [x] 1. `CustomerMaster` 0.8.0 `ibanHolder` (register fragment `zzzz-customer-refund-account-holder.json`); `myBilling` projects it, declares `detail.fields` and `fieldConfigs.iban` `{format: iban, template: "{value} · {ibanHolder}"}`
  - PHPUnit `PortalContributionProviderTest::testCustomerManifestShape`, the contribution golden
- [x] 2. Zuidwaard example set: Wilma's debtor holds `NL98BANK0000123456` and `W. Brands`
- [x] 3. Live: Wilma reads "Rekening voor terugbetalingen: NL98 BANK 0000 1234 56 · W. Brands" on Mijn gegevens
