## ADDED Requirements

### Requirement: REQ-EINV-009 — Factur-X output is checked for conformance in CI before it is claimed

Any CII XML or PDF/A-3 container that Shillinq claims as Factur-X (profile EN 16931) MUST be checked in CI: the CII against the CEN EN 16931 CII business rules, the container against PDF/A-3b with veraPDF. The validators MUST be pinned by version and SHA-256 (for veraPDF, every jar it runs from). The check MUST include at least one failing fixture per standard, so that a green job proves the check can refuse. Until this check is green on real output, REQ-EINV-008 stays in force.

#### Scenario: A non-conformant file fails the build

- **GIVEN** a test fixture with a CII XML or PDF that breaks its standard
- **WHEN** the conformance job runs (the EN 16931 CII rules for the XML, veraPDF for the PDF/A-3)
- **THEN** the job fails and names the rule that broke

@e2e exclude covered by .github/workflows/einvoice-conformance.yml (the invalid fixtures must fail and name their rule)

#### Scenario: A validator that writes no report fails the job

- **GIVEN** veraPDF or Saxon crashes or a jar is missing, so no report is written
- **WHEN** `scripts/einvoice/check-pdfa3.sh` or `scripts/einvoice/check-cii.sh` runs, with or without `--expect-fail`
- **THEN** it exits non-zero as an error and prints the validator's error output, instead of counting the file as FAIL

@e2e exclude a CI-script contract with no user surface; covered by running the scripts against a broken input (exit 4) in the PR that added it

#### Scenario: A negative fixture must fail for its own rule

- **GIVEN** `--expect-rule BR-CO-16` (CII) or `--expect-rule 6.8-3` (PDF/A-3)
- **WHEN** the invalid fixture fails on a different rule, or on none
- **THEN** the job fails and names the rule it expected and the rules it got

@e2e exclude covered by .github/workflows/einvoice-conformance.yml, which passes the expected rule for each invalid fixture
