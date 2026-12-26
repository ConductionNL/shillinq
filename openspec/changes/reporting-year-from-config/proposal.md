# The Iv3 dashboard counts the configured reporting year

## Why

The Iv3 dashboard filtered its "this year" figures on the deprecated token `@currentFiscalYear`,
which the library resolves to the calendar year and plans to remove. In January the tiles then
show an empty new year while the controller is still closing the old one.

## What changes

- The page carries a `config` initial state with `fiscalYear`: the `fiscalYear` app setting when it
  holds a four-digit year, else the current calendar year.
- The app root provides it as `cnAppConfig`, so `@config.fiscalYear` resolves on every manifest page.
- The five Iv3 widget filters read `@config.fiscalYear` instead of `@currentFiscalYear`.

- The admin settings get a "Reporting year" field (four digits, empty means the calendar year); the
  settings service refuses anything else and stores nothing.
