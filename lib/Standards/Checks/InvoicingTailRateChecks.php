<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * VAT rate predicates for the invoicing tail checks
 *
 * The per-category rate predicates (positive, zero, absent) over invoice lines and
 * over document allowance / charge collections, split out of InvoicingTailChecks.
 *
 * @category Standards
 * @package  OCA\Shillinq\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Standards\Checks;

/**
 * Rate predicates shared by the EN 16931 BR-{S,Z,E,AE,IC,G,O}-05..07 rules.
 *
 * Expects the using class to provide a static lines(array): array helper.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
trait InvoicingTailRateChecks {

	/**
	 * Every line of category $cat carries a VAT rate strictly greater than zero
	 * (EN 16931 BR-S-05). Vacuously true when the category is not used on a line.
	 *
	 * @param array<string, mixed> $o The ARInvoice.
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function lineRatePositiveForCategory(array $o, string $cat): bool {
		foreach (self::lines(o: $o) as $line) {
			if ((string)($line['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (is_numeric($line['vatRate'] ?? null) === false || ((float)$line['vatRate']) <= 0.0) {
				return false;
			}
		}

		return true;
	}//end lineRatePositiveForCategory()

	/**
	 * Every line of category $cat carries a VAT rate of exactly zero (EN 16931
	 * BR-{Z,E,AE,IC,G}-05). Vacuously true when the category is not used on a line.
	 *
	 * @param array<string, mixed> $o The ARInvoice.
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function lineRateZeroForCategory(array $o, string $cat): bool {
		foreach (self::lines(o: $o) as $line) {
			if ((string)($line['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (is_numeric($line['vatRate'] ?? null) === false || ((float)$line['vatRate']) !== 0.0) {
				return false;
			}
		}

		return true;
	}//end lineRateZeroForCategory()

	/**
	 * Every line of category $cat ('Not subject to VAT') carries NO VAT rate
	 * (EN 16931 BR-O-05). Vacuously true when the category is not used on a line.
	 *
	 * @param array<string, mixed> $o The ARInvoice.
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function lineRateAbsentForCategory(array $o, string $cat): bool {
		foreach (self::lines(o: $o) as $line) {
			if ((string)($line['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (array_key_exists('vatRate', $line) === true && trim((string)$line['vatRate']) !== '') {
				return false;
			}
		}

		return true;
	}//end lineRateAbsentForCategory()

	/**
	 * Every document allowance / charge of category $cat carries a VAT rate strictly
	 * greater than zero (EN 16931 BR-S-06/07). Vacuously true otherwise.
	 *
	 * @param array<int, array<string, mixed>> $items The collection's items (allowances or charges).
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function collectionRatePositiveForCategory(array $items, string $cat): bool {
		foreach ($items as $item) {
			if ((string)($item['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (is_numeric($item['vatRate'] ?? null) === false || ((float)$item['vatRate']) <= 0.0) {
				return false;
			}
		}

		return true;
	}//end collectionRatePositiveForCategory()

	/**
	 * Every document allowance / charge of category $cat carries a VAT rate of exactly
	 * zero (EN 16931 BR-{Z,E,AE,IC,G}-06/07). Vacuously true otherwise.
	 *
	 * @param array<int, array<string, mixed>> $items The collection's items (allowances or charges).
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function collectionRateZeroForCategory(array $items, string $cat): bool {
		foreach ($items as $item) {
			if ((string)($item['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (is_numeric($item['vatRate'] ?? null) === false || ((float)$item['vatRate']) !== 0.0) {
				return false;
			}
		}

		return true;
	}//end collectionRateZeroForCategory()

	/**
	 * Every document allowance / charge of category $cat ('Not subject to VAT') carries
	 * NO VAT rate (EN 16931 BR-O-06/07). Vacuously true otherwise.
	 *
	 * @param array<int, array<string, mixed>> $items The collection's items (allowances or charges).
	 * @param string $cat The UNTDID 5305 category code.
	 *
	 * @return bool
	 */
	private static function collectionRateAbsentForCategory(array $items, string $cat): bool {
		foreach ($items as $item) {
			if ((string)($item['vatCategory'] ?? '') !== $cat) {
				continue;
			}

			if (array_key_exists('vatRate', $item) === true && trim((string)$item['vatRate']) !== '') {
				return false;
			}
		}

		return true;
	}//end collectionRateAbsentForCategory()
}//end trait
