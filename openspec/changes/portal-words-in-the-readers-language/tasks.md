# Tasks: portal-words-in-the-readers-language

- [x] **Task 1**: `PortalManifestWords`, English source words in every portal manifest, translated per request — PHPUnit `PortalManifestWordsTest`
- [x] **Task 2**: New keys in `l10n/en.json` and `l10n/nl.json`, `.js` rebuilt — `npm run test:l10n-parity`, `npm run check:l10n-js`, `node scripts/backend-l10n-keys.js --check`
- [x] **Task 3**: The golden and the provider tests read through the nl catalogue and are unchanged — PHPUnit `PortalContributionManifestGoldenTest`, `PortalContributionProviderTest`
