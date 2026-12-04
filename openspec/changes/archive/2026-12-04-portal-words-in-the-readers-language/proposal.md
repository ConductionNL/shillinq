# Portal words in the reader's language

## Why

Mijn Zuidwaard on `?lang=en` showed shillinq's Facturen card in Dutch: the portal manifests held
Dutch literals, while portaliq already asks a contributing app in the portal's language (it forces
that language for the provider call) and expects the app to translate its own words with its IL10N.
English is the source language (ADR-007). Noted by demo-portals, 3 Dec 2026.

## What changes

- Every manifest word (page, block, column and action `label`s, the page `group`, the invoice
  state `valueLabels`) is written in English.
- `PortalManifestWords` translates every `label`, `group` and `valueLabels` entry through
  shillinq's IL10N; ids, fields and tones stay as they are.
- The provider takes an optional `IFactory` and runs each audience's manifest through it, with the
  translator resolved per call. Without one it stays English.
- New catalogue keys in `en` and `nl`; Dutch reads exactly as before.
