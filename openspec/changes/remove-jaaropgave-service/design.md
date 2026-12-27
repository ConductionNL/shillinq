# Design

## Decision: remove, not wire

Wiring the service would give shillinq a second jaaropgave next to humaniq's. Nothing in `lib/`, `appinfo/` or the register calls the class, so removal loses no behaviour. Humaniq keys its statement on `jaaropgaafId`. The user and developer guides and the audit checklist now point readers at Humaniq.
