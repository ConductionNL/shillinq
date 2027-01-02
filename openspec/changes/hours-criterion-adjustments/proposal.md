# Hours criterion adjustments

Story: ConductionNL/shillinq#4734

The hours tally only summed typed day entries. WBSO hours, the ZEZ pregnancy-leave fiction and the per-business check had a category code or a spec scenario but no code. `HoursCriterionAdjustments` adds them as pure calculations: the caller persists the result.

- WBSO hours from the WBSO administration become one `R_AND_D_WBSO` entry, minus the S&O hours time tracking already holds.
- Pregnancy leave with a ZEZ benefit adds up to 16 weeks of the prior year's average weekly hours as `FICTION_ZEZ`.
- Each business is checked on its own against the threshold; when none passes, the deduction is refused with the warning code `NO_BUSINESS_MEETS_THRESHOLD`.

Spec: none beyond the three scenarios, already in `openspec/specs/zzp-urencriterium-tracker/spec.md` (REQ-URC-005, REQ-URC-008, REQ-URC-014).
