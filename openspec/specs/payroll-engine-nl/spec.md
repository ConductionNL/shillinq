---
status: done
---

# Spec: payroll-engine-nl

**Status:** done
**Scope:** shillinq

## Requirements

### Requirement: The annual payroll statement is produced by Humaniq, not by Shillinq

The jaaropgave is produced by Humaniq; Shillinq SHALL carry no statement code.

#### Scenario: The jaaropgave has one live home

- **GIVEN** the change is merged
- **WHEN** the code of shillinq is searched for a jaaropgave service
- **THEN** none exists and the docs point at Humaniq
- @e2e exclude covered by NoJaaropgaveServiceTest::testNoCodeIsNamedAfterTheJaaropgave and NoJaaropgaveServiceTest::testTheGuidePointsAtHumaniq (phpunit): no file, class or function in lib/ is named after the jaaropgave, and the payroll user guide names Humaniq for it
