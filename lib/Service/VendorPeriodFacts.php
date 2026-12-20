<?php

/**
 * Vendor Period Facts.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a supplier's monthly scorecard is scored on: the supplier's purchase
 * orders, and the goods receipts, invoices and three-way matches that fall
 * in the period and belong to them.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

/**
 * Collects the period facts of a vendor scorecard run.
 *
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
 */
class VendorPeriodFacts {
	/**
	 * Schema slug for PurchaseOrder records.
	 *
	 * @var string
	 */
	private const SCHEMA_PURCHASE_ORDER = 'PurchaseOrder';

	/**
	 * Schema slug for GoodsReceiptNote records.
	 *
	 * @var string
	 */
	private const SCHEMA_GRN = 'GoodsReceiptNote';

	/**
	 * Schema slug for ThreeWayMatch records.
	 *
	 * @var string
	 */
	private const SCHEMA_THREE_WAY_MATCH = 'ThreeWayMatch';

	/**
	 * Schema slug for SupplierInvoice records.
	 *
	 * @var string
	 */
	private const SCHEMA_SUPPLIER_INVOICE = 'SupplierInvoice';

	/**
	 * The timestamp that places a GRN or a three-way match in a period.
	 *
	 * @var array<string,string>
	 */
	private const PERIOD_DATE_FIELD = [
		self::SCHEMA_GRN => 'receivedAt',
		self::SCHEMA_THREE_WAY_MATCH => 'createdAt',
	];

	/**
	 * Constructor.
	 *
	 * @param SchemaRecordStore $records The register store the facts are read from.
	 */
	public function __construct(
		private readonly SchemaRecordStore $records,
	) {
	}//end __construct()

	/**
	 * Read the supplier-scoped fact tables for the period window: the
	 * supplier's POs and invoices, then the GRNs against those POs and the
	 * three-way matches against those invoices.
	 *
	 * @param VendorScorecardRun $run The run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function collect(VendorScorecardRun $run): void {
		$run->poIds = $this->supplierPurchaseOrdersById(run: $run);
		$supplierInvoices = $this->records->findAll(
			schema: self::SCHEMA_SUPPLIER_INVOICE,
			filters: ['supplierId' => $run->supplierId, 'administrationId' => $run->administrationId]
		);
		$run->grns = $this->periodGrnsForSupplier(run: $run);
		$run->invoiceIds = $this->periodInvoiceIds(run: $run, supplierInvoices: $supplierInvoices);
		$run->matches = $this->periodMatchesForSupplier(run: $run);
	}//end collect()

	/**
	 * The supplier's purchase orders, keyed by id.
	 *
	 * @param VendorScorecardRun $run The run.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function supplierPurchaseOrdersById(VendorScorecardRun $run): array {
		$purchaseOrders = $this->records->findAll(
			schema: self::SCHEMA_PURCHASE_ORDER,
			filters: ['supplierId' => $run->supplierId, 'administrationId' => $run->administrationId]
		);
		$poIds = [];
		foreach ($purchaseOrders as $po) {
			$id = $this->idOf(row: $po);
			if ($id !== '') {
				$poIds[$id] = $po;
			}
		}

		return $poIds;
	}//end supplierPurchaseOrdersById()

	/**
	 * The period's GRNs (by receivedAt), constrained to the supplier's POs.
	 *
	 * @param VendorScorecardRun $run The run, with its POs read.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function periodGrnsForSupplier(VendorScorecardRun $run): array {
		$periodGrns = $this->administrationRowsInPeriod(run: $run, schema: self::SCHEMA_GRN);
		$poIds = $run->poIds;

		return array_values(
			array_filter(
				$periodGrns,
				static fn (array $grn): bool => self::grnReferencesAnyPo(grn: $grn, poIds: $poIds)
			)
		);
	}//end periodGrnsForSupplier()

	/**
	 * Whether the GRN references one of the supplier's POs.
	 *
	 * @param array<string,mixed>               $grn   The GRN.
	 * @param array<string,array<string,mixed>> $poIds Supplier POs keyed by id.
	 *
	 * @return bool
	 */
	private static function grnReferencesAnyPo(array $grn, array $poIds): bool {
		foreach ((array)($grn['poIds'] ?? []) as $poId) {
			if (isset($poIds[(string)$poId]) === true) {
				return true;
			}
		}

		return false;
	}//end grnReferencesAnyPo()

	/**
	 * The administration's rows of $schema dated inside the run's period
	 * window, by the schema's PERIOD_DATE_FIELD.
	 *
	 * @param VendorScorecardRun $run    The run.
	 * @param string             $schema GRN or three-way-match schema slug.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function administrationRowsInPeriod(VendorScorecardRun $run, string $schema): array {
		return $this->filterByDate(
			rows:  $this->records->findAll(
				schema: $schema,
				filters: ['administrationId' => $run->administrationId]
			),
			field: self::PERIOD_DATE_FIELD[$schema],
			from:  $run->from,
			to:    $run->to
		);
	}//end administrationRowsInPeriod()

	/**
	 * The ids of the supplier's invoices dated in the period (by invoiceDate).
	 *
	 * @param VendorScorecardRun             $run              The run.
	 * @param array<int,array<string,mixed>> $supplierInvoices The supplier's invoices.
	 *
	 * @return array<string,true>
	 */
	private function periodInvoiceIds(VendorScorecardRun $run, array $supplierInvoices): array {
		$periodInvoices = $this->filterByDate(
			rows:  $supplierInvoices,
			field: 'invoiceDate',
			from:  $run->from,
			to:    $run->to
		);

		return $this->idSetOf(rows: $periodInvoices);
	}//end periodInvoiceIds()

	/**
	 * The non-empty ids of $rows as a set (id => true).
	 *
	 * @param array<int,array<string,mixed>> $rows OR rows.
	 *
	 * @return array<string,true>
	 */
	private function idSetOf(array $rows): array {
		$ids = [];
		foreach ($rows as $row) {
			$id = $this->idOf(row: $row);
			if ($id !== '') {
				$ids[$id] = true;
			}
		}

		return $ids;
	}//end idSetOf()

	/**
	 * The period's three-way matches (by createdAt), constrained to the
	 * supplier's period invoices.
	 *
	 * @param VendorScorecardRun $run The run, with its invoice ids read.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function periodMatchesForSupplier(VendorScorecardRun $run): array {
		$periodMatches = $this->administrationRowsInPeriod(run: $run, schema: self::SCHEMA_THREE_WAY_MATCH);
		$invoiceIds = $run->invoiceIds;

		return array_values(
			array_filter(
				$periodMatches,
				static fn (array $match): bool => self::matchOfAnyInvoice(match: $match, invoiceIds: $invoiceIds)
			)
		);
	}//end periodMatchesForSupplier()

	/**
	 * Whether the three-way match belongs to one of the supplier's period
	 * invoices.
	 *
	 * @param array<string,mixed> $match      The three-way match.
	 * @param array<string,true>  $invoiceIds The supplier's period invoice ids.
	 *
	 * @return bool
	 */
	private static function matchOfAnyInvoice(array $match, array $invoiceIds): bool {
		$invoiceId = (string)($match['invoiceId'] ?? '');
		if ($invoiceId === '') {
			return false;
		}

		return isset($invoiceIds[$invoiceId]);
	}//end matchOfAnyInvoice()

	/**
	 * Reduce an ISO timestamp to its date component.
	 *
	 * @param string $iso ISO timestamp.
	 *
	 * @return string Date in YYYY-MM-DD or the trimmed input when shorter.
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function dateOnly(string $iso): string {
		$trimmed = trim($iso);
		if (strlen($trimmed) >= 10) {
			return substr($trimmed, 0, 10);
		}

		return $trimmed;
	}//end dateOnly()

	/**
	 * Filter rows by a date-field window (inclusive).
	 *
	 * @param array<int,array<string,mixed>> $rows Source rows.
	 * @param string $field Field to inspect.
	 * @param string $from Lower bound YYYY-MM-DD.
	 * @param string $to Upper bound YYYY-MM-DD.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function filterByDate(array $rows, string $field, string $from, string $to): array {
		$result = [];
		foreach ($rows as $row) {
			$value = $this->dateOnly(iso: (string)($row[$field] ?? ''));
			if ($value === '') {
				continue;
			}

			if ($value >= $from && $value <= $to) {
				$result[] = $row;
			}
		}

		return $result;
	}//end filterByDate()

	/**
	 * Extract a stable id from an OR row.
	 *
	 * @param array<string,mixed> $row OR row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-06-14-bookkeeping-purchase-order-3way-10-vendor-performance/tasks.md
	 */
	public function idOf(array $row): string {
		$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
		return $id;
	}//end idOf()
}//end class
