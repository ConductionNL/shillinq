## Why

workspace-demo's `business` setup shows Zuidwaard Installatietechniek, a fictitious installer of heat pumps and solar panels in the Zuiddrecht region. Its invoices, purchasing and payments live in shillinq. OpenRegister ships the cast (openregister#11603).

## What changes

- `lib/Settings/example-sets/zuidwaard.json`, 23 objects in the shipped default administration ADM-001: four customers with five sales invoices (a sent down payment, a draft down payment, two paid, one overdue at the first reminder), two suppliers, three purchase orders with their lines (received, sent, waiting for approval), the matched and approved supplier invoice of the received order and this week's payment run that pays it. Days are offsets; IBANs are demo values.
- `tests/Unit/Settings/ZuidwaardFinanceTest.php`: invoices add up, purchase orders are their lines, the payment run pays the approved invoice.

## Impact

Data only, no code.
