# Proposal: the balance sheet on OpenRegister's report engine

The balance sheet is computed today by `BalanceSheetReportGenerator` and `StatementCalculator::balancesAsOf`, inside shillinq. This change makes it a report template, `statement-balance-sheet`, that OpenRegister's report engine renders, exports and schedules with the reader's rights. The app keeps no report code of its own for it.

Refs ConductionNL/shillinq#4283
