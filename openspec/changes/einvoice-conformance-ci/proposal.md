# Proposal: einvoice-conformance-ci

## Why

REQ-EINV-008 forbids calling Shillinq's PDF export Factur-X while it carries no CII. Before the stories that add CII output can lift that, the fleet needs a check that refuses a non-conformant file, so that no Factur-X claim ever ships unverified. The profile is EN 16931 (Factur-X EN 16931, which DE and FR buyers accept).

## What changes

- A CI workflow, `E-invoicing conformance`, checks every CII fixture against the CEN EN 16931 CII business rules and every PDF fixture against PDF/A-3b. Valid fixtures must pass; invalid fixtures must fail and the job names the rule that broke.
- The validators are downloaded at pinned versions with SHA-256 checksums: the KoSIT validator distribution (its Saxon runs the rules), the CEN EN 16931 CII artefacts, and veraPDF 1.26.2 for the PDF/A-3 container, its jars fetched from Maven Central and each checked against a committed checksum list.
- One passing and one failing fixture per standard: a CII whose amount due breaks BR-CO-16, and a PDF without the `/AFRelationship` entry.

## Impact

- `.github/workflows/einvoice-conformance.yml`, `scripts/einvoice/`, `tests/fixtures/einvoice/`, `REUSE.toml`.
- No runtime behaviour changes; REQ-EINV-008 stays in force until CII output exists.
- Tracks ConductionNL/shillinq#4347 (source ConductionNL/shillinq#1117).
