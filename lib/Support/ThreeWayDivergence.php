<?php

/**
 * ThreeWayDivergence (extracted methods).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Standards
 * @package  OCA\Shillinq\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Support;


/**
 * Divergence calculation and tolerance evaluation of ThreeWayMatchingEngine.
 * Uses the host class members through $this and self::.
 *
 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
 */
trait ThreeWayDivergence {
	/**
	 * Compute per-field divergence for one (invoice, PO, GRN) tuple.
	 *
	 * Emitted fields (when applicable):
	 *  - unitPrice: signed delta in cents (invoice - po), with percentage
	 *    in basis points of the PO unit price;
	 *  - quantity: signed delta in thousandths (invoice - grnAccepted),
	 *    falling back to (invoice - poOrdered) when GRN is absent;
	 *  - vat: signed delta in cents (invoice vatAmount - po vatAmount);
	 *  - deliveryDate: signed delta in days (grn received - po expected).
	 *
	 * Each entry carries an `expected` + `actual` pair for the
	 * divergenceDetails JSON. Missing PO/GRN lines yield a presence
	 * marker so the caller can still classify the row.
	 *
	 * @param array<string,mixed> $invoiceLine Invoice line item.
	 * @param array<string,mixed>|null $poLine Matched PO line (or null).
	 * @param array<string,mixed>|null $grnLine Matched GRN line (or null).
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
	 */
	public function calculateDivergence(array $invoiceLine, ?array $poLine, ?array $grnLine): array {
		if ($poLine === null) {
			return [$this->missingPoLineDelta()];
		}

		$deltas = [
			$this->unitPriceDelta(invoiceLine: $invoiceLine, poLine: $poLine),
			$this->quantityDelta(invoiceLine: $invoiceLine, expected: $this->expectedQuantity(poLine: $poLine, grnLine: $grnLine)),
			$this->vatDelta(invoiceLine: $invoiceLine, poLine: $poLine),
		];

		if ($grnLine === null) {
			$deltas[] = $this->missingGrnLineDelta();
		}

		// Delivery-date delta in days (only meaningful when a GRN is
		// present, since the PO's expected date is what the receipt
		// matched against).
		$dateDelta = $this->deliveryDateDelta(poLine: $poLine, grnLine: $grnLine);
		if ($dateDelta !== null) {
			$deltas[] = $dateDelta;
		}

		return $deltas;
	}//end calculateDivergence()

	/**
	 * The presence marker of an invoice line without a matching PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function missingPoLineDelta(): array {
		return [
			'field' => 'po_line',
			'expected' => 'matched',
			'actual' => 'missing',
			'deltaCents' => null,
			'deltaPercentage' => null,
		];

	}//end missingPoLineDelta()

	/**
	 * The presence marker of an invoice line without an accepted receipt line.
	 *
	 * @return array<string,mixed>
	 */
	private function missingGrnLineDelta(): array {
		return [
			'field' => 'grn_line',
			'expected' => 'received',
			'actual' => 'missing',
			'deltaCents' => null,
			'deltaPercentage' => null,
		];

	}//end missingGrnLineDelta()

	/**
	 * Unit-price delta in cents (integer arithmetic), with its percentage in
	 * basis points of the PO unit price.
	 *
	 * @param array<string,mixed> $invoiceLine Invoice line item.
	 * @param array<string,mixed> $poLine      Matched PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function unitPriceDelta(array $invoiceLine, array $poLine): array {
		$invoiceUnitPriceCents = (int)($invoiceLine['unitPrice'] ?? 0);
		$poUnitPriceCents = (int)($poLine['unitPrice'] ?? 0);
		$unitPriceDelta = $invoiceUnitPriceCents - $poUnitPriceCents;

		return [
			'field' => 'unitPrice',
			'expected' => $poUnitPriceCents,
			'actual' => $invoiceUnitPriceCents,
			'deltaCents' => $unitPriceDelta,
			'deltaPercentage' => $this->basisPointsOf(delta: $unitPriceDelta, base: $poUnitPriceCents),
		];

	}//end unitPriceDelta()

	/**
	 * A signed delta in basis points of the absolute base; 0 for a zero base.
	 *
	 * @param int $delta The signed delta.
	 * @param int $base  The expected value.
	 *
	 * @return int
	 */
	private function basisPointsOf(int $delta, int $base): int {
		if ($base === 0) {
			return 0;
		}

		return (int)round((($delta * 10000) / abs($base)), 0, PHP_ROUND_HALF_UP);

	}//end basisPointsOf()

	/**
	 * The quantity the invoice line is held against, in thousandths: the GRN
	 * accepted (else received) quantity, falling back to the PO ordered
	 * quantity when the GRN line is absent. The missing receipt line is
	 * reported by its own presence marker.
	 *
	 * @param array<string,mixed>      $poLine  Matched PO line.
	 * @param array<string,mixed>|null $grnLine Matched GRN line (or null).
	 *
	 * @return array{quantity:int,source:string}
	 */
	private function expectedQuantity(array $poLine, ?array $grnLine): array {
		if ($grnLine !== null) {
			return [
				'quantity' => $this->thousandths(value: (float)($grnLine['quantityAccepted'] ?? $grnLine['quantityReceived'] ?? 0)),
				'source' => 'grn',
			];
		}

		return [
			'quantity' => $this->thousandths(value: (float)($poLine['quantityOrdered'] ?? 0)),
			'source' => 'po',
		];

	}//end expectedQuantity()

	/**
	 * Quantity delta in thousandths against the expected quantity.
	 *
	 * @param array<string,mixed>                $invoiceLine Invoice line item.
	 * @param array{quantity:int,source:string} $expected    From expectedQuantity().
	 *
	 * @return array<string,mixed>
	 */
	private function quantityDelta(array $invoiceLine, array $expected): array {
		$invoiceQty = $this->thousandths(value: (float)($invoiceLine['quantity'] ?? 0));
		$expectedQty = $expected['quantity'];

		return [
			'field' => 'quantity',
			'expected' => $expectedQty,
			'actual' => $invoiceQty,
			'deltaCents' => null,
			'deltaPercentage' => $this->basisPointsOf(delta: ($invoiceQty - $expectedQty), base: $expectedQty),
			'source' => $expected['source'],
		];

	}//end quantityDelta()

	/**
	 * VAT delta in cents — invoice vatRate × invoice lineExtension vs PO
	 * vatAmount. The invoice schema carries vatRate as a fraction (0.21);
	 * the PO schema carries vatRate as basis points (2100) and vatAmount in
	 * cents. Both are computed in cents to compare.
	 *
	 * @param array<string,mixed> $invoiceLine Invoice line item.
	 * @param array<string,mixed> $poLine      Matched PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function vatDelta(array $invoiceLine, array $poLine): array {
		$invoiceLineExt = (int)($invoiceLine['lineExtension'] ?? 0);
		$invoiceVatRate = (float)($invoiceLine['vatRate'] ?? 0);
		$invoiceVatCents = (int)round(($invoiceLineExt * $invoiceVatRate), 0, PHP_ROUND_HALF_UP);
		$poVatCents = (int)($poLine['vatAmount'] ?? 0);

		return [
			'field' => 'vat',
			'expected' => $poVatCents,
			'actual' => $invoiceVatCents,
			'deltaCents' => $invoiceVatCents - $poVatCents,
			'deltaPercentage' => null,
		];

	}//end vatDelta()

	/**
	 * Delivery-date delta in days, or null without a GRN line or a date.
	 *
	 * GRN lines don't carry a per-line date; the parent GRN receivedAt is
	 * added by the matcher as $grnLine['_receivedAt'] when known. When
	 * absent, the date delta is skipped.
	 *
	 * @param array<string,mixed>      $poLine  Matched PO line.
	 * @param array<string,mixed>|null $grnLine Matched GRN line (or null).
	 *
	 * @return array<string,mixed>|null
	 */
	private function deliveryDateDelta(array $poLine, ?array $grnLine): ?array {
		if ($grnLine === null) {
			return null;
		}

		return $this->datedDelta(
			expectedDate: trim((string)($poLine['expectedDeliveryDate'] ?? '')),
			actualDate: trim((string)($grnLine['_receivedAt'] ?? ''))
		);

	}//end deliveryDateDelta()

	/**
	 * The delivery-date delta entry for two dates, or null when either is empty.
	 *
	 * @param string $expectedDate The PO's expected delivery date.
	 * @param string $actualDate   The GRN's received-at timestamp.
	 *
	 * @return array<string,mixed>|null
	 */
	private function datedDelta(string $expectedDate, string $actualDate): ?array {
		if ($expectedDate === '' || $actualDate === '') {
			return null;
		}

		return [
			'field' => 'deliveryDate',
			'expected' => $expectedDate,
			'actual' => substr($actualDate, 0, 10),
			'deltaCents' => null,
			'deltaPercentage' => null,
			'deltaDays' => $this->dateDeltaDays(expected: $expectedDate, actual: $actualDate),
		];

	}//end datedDelta()

	/**
	 * Decide whether a single divergence entry is within tolerance.
	 *
	 * Dispatches on the field name to the right ToleranceProfileService
	 * predicate. unitPrice + lineTotal + vat use the "more permissive"
	 * price rule; quantity uses the proportional quantity rule;
	 * deliveryDate uses the absolute day rule; everything else (presence
	 * markers etc.) is treated as "not within tolerance" so the engine
	 * defers the call to the exception workflow.
	 *
	 * @param array<string,mixed> $divergence Divergence entry.
	 * @param array<string,mixed>|null $profile Applicable ToleranceProfile (or null).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
	 */
	public function evaluateTolerance(array $divergence, ?array $profile): bool {
		$field = (string)($divergence['field'] ?? '');
		if (in_array($field, ['unitPrice', 'lineTotal', 'vat'], true) === true) {
			return $this->priceWithinTolerance(divergence: $divergence, profile: $profile);
		}

		if ($field === 'quantity') {
			return $this->quantityWithinTolerance(divergence: $divergence, profile: $profile);
		}

		if ($field === 'deliveryDate') {
			$delta = (int)($divergence['deltaDays'] ?? 0);
			return $this->toleranceService->evaluateDateVariance(deltaDays: $delta, profile: $profile);
		}

		// Presence markers (po_line missing etc.) are never within tolerance.
		return false;

	}//end evaluateTolerance()

	/**
	 * The "more permissive" price rule for a unitPrice, lineTotal or vat entry.
	 *
	 * @param array<string,mixed>      $divergence Divergence entry.
	 * @param array<string,mixed>|null $profile    Applicable ToleranceProfile (or null).
	 *
	 * @return bool
	 */
	private function priceWithinTolerance(array $divergence, ?array $profile): bool {
		$expected = (int)($divergence['expected'] ?? 0);
		$actual = (int)($divergence['actual'] ?? 0);
		return $this->toleranceService->evaluateWithinTolerance(
			expectedCents: $expected,
			actualCents:   $actual,
			profile:       $profile
		);

	}//end priceWithinTolerance()

	/**
	 * The proportional quantity rule for a quantity entry.
	 *
	 * @param array<string,mixed>      $divergence Divergence entry.
	 * @param array<string,mixed>|null $profile    Applicable ToleranceProfile (or null).
	 *
	 * @return bool
	 */
	private function quantityWithinTolerance(array $divergence, ?array $profile): bool {
		$expected = (int)($divergence['expected'] ?? 0);
		$actual = (int)($divergence['actual'] ?? 0);
		return $this->toleranceService->evaluateQuantityVariance(
			expectedThousandths: $expected,
			actualThousandths:   $actual,
			profile:             $profile
		);

	}//end quantityWithinTolerance()
}
