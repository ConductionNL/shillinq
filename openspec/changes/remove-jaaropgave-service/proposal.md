# Remove the unused jaaropgave service

`PayrollJaaropgaveService` has no caller in shillinq. Humaniq already produces the jaaropgaaf (`lib/Settings/register.d/hr-documents.json`, `HrDocumentService`), and payroll is humaniq's domain, so the class, its test and the docs that name it are removed.

Story: ConductionNL/shillinq#4344.
