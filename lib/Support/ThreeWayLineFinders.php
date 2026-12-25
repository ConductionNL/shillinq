<?php

/**
 * ThreeWayLineFinders (extracted methods).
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
 * PO and GRN line finders and PO field extraction of ThreeWayMatchingEngine.
 * Uses the host class members through $this and self::.
 *
 * @spec openspec/specs/bookkeeping-three-way-matching-engine/spec.md
 */
trait ThreeWayLineFinders {
	/**
	 * Pick the PO line that best matches an invoice line — exact product
	 * code wins; line-number fallback when product codes are absent.
	 *
	 * @param array<int,array<string,mixed>> $poLines PO lines.
	 * @param string $productCode Invoice product code.
	 * @param int $lineNumber Invoice line number.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findPoLine(array $poLines, string $productCode, int $lineNumber): ?array {
		$byCode = $this->poLineWithProductCode(poLines: $poLines, productCode: $productCode);
		if ($byCode !== null) {
			return $byCode;
		}

		return $this->poLineWithNumber(poLines: $poLines, lineNumber: $lineNumber);
	}//end findPoLine()

	/**
	 * The first PO line carrying the product code; none for an empty code.
	 *
	 * @param array<int,array<string,mixed>> $poLines     PO lines.
	 * @param string                         $productCode Invoice-side product code.
	 *
	 * @return array<string,mixed>|null
	 */
	private function poLineWithProductCode(array $poLines, string $productCode): ?array {
		if ($productCode === '') {
			return null;
		}

		foreach ($poLines as $poLine) {
			if ((string)($poLine['productOrServiceCode'] ?? '') === $productCode) {
				return $poLine;
			}
		}

		return null;

	}//end poLineWithProductCode()

	/**
	 * The first PO line with the line number; none for a non-positive number.
	 *
	 * @param array<int,array<string,mixed>> $poLines    PO lines.
	 * @param int                            $lineNumber Invoice-side line number.
	 *
	 * @return array<string,mixed>|null
	 */
	private function poLineWithNumber(array $poLines, int $lineNumber): ?array {
		if ($lineNumber <= 0) {
			return null;
		}

		foreach ($poLines as $poLine) {
			if ((int)($poLine['lineNumber'] ?? 0) === $lineNumber) {
				return $poLine;
			}
		}

		return null;

	}//end poLineWithNumber()

	/**
	 * Pick the GRN line whose poLineId matches the given PO line id. When
	 * multiple receipts land against the same PO line (partial-receipt
	 * case) the quantities are summed so the comparison stays bit-exact.
	 *
	 * @param array<int,array<string,mixed>> $grnLines GRN lines.
	 * @param string $poLineId PO line id to match.
	 *
	 * @return array<string,mixed>|null
	 */
	private function findGrnLine(array $grnLines, string $poLineId): ?array {
		if ($poLineId === '') {
			return null;
		}

		$candidates = $this->grnLinesFor(grnLines: $grnLines, poLineId: $poLineId);
		if ($candidates === []) {
			return null;
		}

		if (count($candidates) === 1) {
			return $candidates[0];
		}

		return $this->summedGrnLine(candidates: $candidates);
	}//end findGrnLine()

	/**
	 * The GRN lines received against a PO line.
	 *
	 * @param array<int,array<string,mixed>> $grnLines GRN lines.
	 * @param string                         $poLineId PO line id to match.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function grnLinesFor(array $grnLines, string $poLineId): array {
		$candidates = [];
		foreach ($grnLines as $grnLine) {
			if ((string)($grnLine['poLineId'] ?? '') === $poLineId) {
				$candidates[] = $grnLine;
			}
		}

		return $candidates;

	}//end grnLinesFor()

	/**
	 * Multi-receipt: the first line with accepted + received summed across
	 * all matching lines, so the engine sees one canonical row.
	 *
	 * @param array<int,array<string,mixed>> $candidates GRN lines of one PO line.
	 *
	 * @return array<string,mixed>
	 */
	private function summedGrnLine(array $candidates): array {
		$accepted = 0.0;
		$received = 0.0;
		foreach ($candidates as $grnLine) {
			$accepted += (float)($grnLine['quantityAccepted'] ?? 0);
			$received += (float)($grnLine['quantityReceived'] ?? 0);
		}

		$first = $candidates[0];
		$first['quantityAccepted'] = $accepted;
		$first['quantityReceived'] = $received;
		return $first;

	}//end summedGrnLine()

	/**
	 * Extract the product category to feed the tolerance scope resolver.
	 * Currently the PO line schema does not carry an explicit category
	 * (slice 01's `productOrServiceCode` is the catalogue FK) so we
	 * return ''; the category-scope branch of the tolerance resolver
	 * then short-circuits.
	 *
	 * @param array<int,array<string,mixed>> $poLines PO lines.
	 *
	 * @return string
	 */
	private function extractProductCategory(array $poLines): string {
		foreach ($poLines as $poLine) {
			$category = trim((string)($poLine['productCategory'] ?? ''));
			if ($category !== '') {
				return $category;
			}
		}

		return '';
	}//end extractProductCategory()

	/**
	 * Extract the GL account from the first PO line that carries one;
	 * used by the tolerance scope resolver's gl_account tier.
	 *
	 * @param array<int,array<string,mixed>> $poLines PO lines.
	 *
	 * @return string
	 */
	private function extractGlAccount(array $poLines): string {
		foreach ($poLines as $poLine) {
			$account = trim((string)($poLine['glAccount'] ?? ''));
			if ($account !== '') {
				return $account;
			}
		}

		return '';
	}//end extractGlAccount()
}
