# Tasks

- [x] 1.1 `BillablePeriodInvoiceService` reads a negative unit price and refuses a month whose lines add up below zero (`lib/Service/BillablePeriodInvoiceService.php`, `tests/Unit/Service/BillablePeriodInvoiceServiceTest.php`).
- [x] 1.2 Schemas: no minimum on `UsageRatePlan.unitPriceCents` (0.2.0), `MeterReading.ratedAmount` (0.4.0), `BillableInvoiceLine.costAmount` and `vatAmount` (0.3.0); info.xml moved, version lock recorded.
- [x] 1.3 A credit reading lowers the drafted invoice through the unchanged `InvoiceGenerationService::draftInvoice()` (`tests/Unit/Service/MeteredInvoiceGenerationTest.php`).
