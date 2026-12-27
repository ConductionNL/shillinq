# Tasks: einvoice-conformance-ci

- [x] Decided in refinement: profile EN 16931; the KoSIT validator distribution and the CEN EN 16931 CII artefacts for the XML, veraPDF (PDF/A-3b) for the container, downloaded in a dedicated CI job with pinned versions and SHA-256 checksums
- [ ] Add the job with one passing and one failing fixture per standard (CII done: `scripts/einvoice/check-cii.sh`, BR-CO-16 fixture; PDF/A-3 with veraPDF to follow)
