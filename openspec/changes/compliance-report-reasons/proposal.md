# The compliance report says why a rule failed and shows no score without rules

The draft report saved on activation listed only pass or fail per rule, scored an account with no rule at 100, and the register carried two formula strings (`x-openregister-calculations` for the score and the results) that OpenRegister never evaluated, since `CreateComplianceReportAction` writes both.

- Each failed rule in `criteriaResults` carries a `reason` in plain words: the IBAN pattern that did not match, the approval that is still pending, the account that shares the IBAN, or the rule type that has no check.
- With no rule to evaluate, `complianceScore` is null and the report's `evaluationNote` says no rule was evaluated.
- The unevaluated formula strings are removed from the register; the schema descriptions say the action writes the values.

Story: ConductionNL/shillinq#5516
