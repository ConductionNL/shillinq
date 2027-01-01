# Invoice export VAT route

Since `InvoiceVatRouteListener` writes the VAT route on save, every destination that is not an OSS member state got `vatRoute: domestic`, because `OssInvoiceRouter` answered `domestic` for the Netherlands and for countries outside the EU alike. A bookkeeper could not tell a zero-rated export from a Dutch sale, and the sale did not land on the export line of the VAT return.

## What changes
- `OssRateResolver::isNonEuDestination()` says whether a known country lies outside the EU and is not the Netherlands.
- `OssInvoiceRouter::route()` answers `export` (reason `oss.route.export`, no warning) for such a destination, for a consumer and for a business sale. A blank country is still unrouted and the Netherlands stays `domestic`.
- The `vatRoute` enum of `ARInvoice` and `Invoice` gains `export` (`lib/Settings/register.d/invoice-save-vat-route.json`, `Invoice` schema 0.1.2). The app version is raised to 0.6.0-beta.35 so the register is re-imported.

## Not in scope
- Whether goods and services outside the EU need separate routes is a bookkeeping question. Both are `export` here; a later change can split them.
- The webshop order's own `vatRoute` enum is unchanged.

Story: ConductionNL/shillinq#5030.
