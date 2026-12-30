## ADDED Requirements

### Requirement: REQ-EINV-009 — Factur-X output is checked for conformance in CI before it is claimed

Any CII XML or PDF/A-3 container that Shillinq claims as Factur-X (profile EN 16931) MUST be checked in CI: the CII against the CEN EN 16931 CII business rules, the container against PDF/A-3b with veraPDF. The validators MUST be pinned by version and SHA-256 (for veraPDF, every jar it runs from). The check MUST include at least one failing fixture per standard, so that a green job proves the check can refuse. Until this check is green on real output, REQ-EINV-008 stays in force.

#### Scenario: A non-conformant file fails the build

- **GIVEN** a test fixture with a CII XML or PDF that breaks its standard
- **WHEN** the conformance job runs (the EN 16931 CII rules for the XML, veraPDF for the PDF/A-3)
- **THEN** the job fails and names the rule that broke

@e2e exclude covered by .github/workflows/einvoice-conformance.yml (the invalid fixtures must fail and name their rule)
