# Tasks: invoice-save-vat-route

- [x] 1. Find the invoice save seam that a register declaration can name (a schema `handler`, or the object-save event the webshop invoicer already uses), and write it in the change's design
- [x] 2. Declare the route step on the invoice schema in a `register.d` fragment, calling `OssInvoiceRouter::route()` and merging its `ossContext`
- [x] 3. Surface the reclassification warning on the saved invoice
- [x] 4. Unit tests for the four scenarios
