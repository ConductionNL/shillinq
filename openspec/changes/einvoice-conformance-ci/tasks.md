# Tasks: einvoice-conformance-ci

- [x] Decided in refinement: profile EN 16931; the KoSIT validator distribution and the CEN EN 16931 CII artefacts for the XML, veraPDF (PDF/A-3b) for the container, downloaded in a dedicated CI job with pinned versions and SHA-256 checksums
- [x] Add the job with one passing and one failing fixture per standard: `scripts/einvoice/check-cii.sh` (BR-CO-16) and `scripts/einvoice/check-pdfa3.sh` (6.8-3, no AFRelationship)
- [x] Treat an empty report as an error in both scripts and both modes (story #4945)
- [x] Add `--expect-rule` and use it in `.github/workflows/einvoice-conformance.yml` (story #4945)
- [x] Show Saxon's stderr when `check-cii.sh` gets no report (story #4945)
