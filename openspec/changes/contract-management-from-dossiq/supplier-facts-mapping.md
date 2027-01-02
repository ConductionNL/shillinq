# Supplier facts from Dossiq: where each one lands in Shillinq

Working note for ConductionNL/shillinq#5526. It maps Dossiq's seven supplier fragments in
`lib/Settings/register.d/` (Dossiq `main`) onto Shillinq's schemas. Shillinq has no `Supplier`
schema: a supplier is the `supplierId` string that `SupplierQualification` and `PurchaseOrder`
share (procurement-governance). So the supplier-level facts go onto `SupplierQualification`, the
one record per supplier, and no second supplier record is added.

| Dossiq fragment | Dossiq schema and properties | Shillinq target | Decision |
|---|---|---|---|
| `96-supplier-contract-status.json` | `supplierContract.status` | `Contract.status` (contract-lifecycle-management: draft, active, expiring, expired, renewed, terminated) | Already covered. Map Dossiq's values onto the lifecycle states; add none. |
| `99-supplier-contract-term.json` | `supplierContract.termMonths`, `termReason` | `Contract` | Add `termMonths` (integer, derived from `startDate`/`endDate` when both exist) and `termReason` (string). |
| `99-supplier-delivery.json` | `supplierDelivery` (supplier, contract, reference, dueAt, deliveredAt, deviation, slaBreached, onTimePoints, deviationPoints, slaPoints) | new `SupplierDelivery` | Shillinq's `Delivery` is an outgoing shipment on a SalesOrder, so a supplier's delivery against a contract is its own schema: `supplierId`, `contract` (relation to `Contract`), `reference`, `dueAt`, `deliveredAt`, `deviation`, `slaBreached`. The three point fields are scorecard numbers: derive them with `x-openregister-calculations` instead of storing them (REQ-PG-009). |
| `99-supplier-qualification.json` | `procurementSupplierQualification` (supplier, questionnaire, title, summary, responses, supportingDocuments, outcome, validUntil, reviewedBy, reviewedAt, validityStanding) and `qualificationQuestionnaire` | `SupplierQualification` plus new `QualificationQuestionnaire` | Merge: `supplier` is `supplierId`, `supportingDocuments` is `requiredDocuments`, `reviewedBy`/`reviewedAt` are `qualifiedBy`/`qualifiedAt`, and `outcome` is `statusCode`. The `qualify` transition stays the only way to `qualified` (REQ-PG-007), so the purchase-order guard keeps reading `statusCode`. New on `SupplierQualification`: `questionnaire` (relation), `responses`, `summary`, `validUntil`. The questionnaire becomes its own schema `QualificationQuestionnaire` (key, title, edition, questions, active). |
| `99-supplier-qualification-standing.json` | `supplier.status`, `qualificationLevel`, `qualificationValidUntil`, `qualificationStanding` | `SupplierQualification` | `qualificationValidUntil` is `validUntil` above. `qualificationStanding` and Dossiq's `validityStanding` are one derived value (valid, expiring, expired) computed from `validUntil` and `requiredDocuments[].expiresAt`. `qualificationLevel` is added as an enum. `supplier.status` is the lifecycle `statusCode`. |
| `99-contact-moment-about-supplier.json` | `contactmoment.supplier` | none in Shillinq | Shillinq has no contact-moment schema; contact moments are Pipelinq's. Keep the reference there (Pipelinq's contact moment names the `supplierId`), and do not add a contact-moment schema to Shillinq. This needs confirming in the PR. |
| `77-supplier-notices.json` | `x-openregister-notifications` on supplierMessage, supplierContract, caseSupplierInvoice, supplierTender | `Contract`, `SupplierInvoice` | Carry the contract and supplier-invoice notices over as `x-openregister-notifications` on the Shillinq schemas (`supplierContractExpiring` on `Contract`, `supplierInvoiceDue` on `SupplierInvoice`). Shillinq has no supplier contact record, so both schemas get an optional `supplierContactEmail` and the notices mail that field. Supplier messages and tenders stay in Dossiq until a story moves them. |

Names are English throughout; Dossiq's names already were. The fragment will be
`lib/Settings/register.d/supplier-facts-from-dossiq.json`, with a register validation test next
to `tests/validate-registers.js`.
