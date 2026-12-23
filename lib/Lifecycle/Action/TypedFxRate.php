<?php

/**
 * Shillinq TypedFxRate
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The exchange-rate fields of a posting line: a rate typed by hand on the
 * line (with its reason) and the rate snapshot a booked line writes onto its
 * GL line. Used by MaterialiseGlTransactionAction when it books a posting in
 * a foreign currency.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use RuntimeException;

/**
 * The typed-rate and rate-snapshot fields of a posting line.
 */
final class TypedFxRate {

	/**
	 * The snapshot fields a foreign-currency line carries onto its GL line.
	 *
	 * @var array<int,string>
	 */
	private const FX_FIELDS = [
		'transactionAmount',
		'transactionCurrency',
		'baseCurrencyAmount',
		'baseCurrency',
		'fxRate',
		'fxRateSource',
		'fxRateDate',
	];

	/**
	 * Refuse a typed rate that is not a positive number or has no reason.
	 *
	 * @param array<string,mixed> $line   The line, carrying `typedFxRate`.
	 * @param int                 $number Its 1-based position, for the message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the typed rate is not positive or has no reason.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	public static function assertValid(array $line, int $number): void {
		if (is_numeric($line['typedFxRate']) === false || (float)$line['typedFxRate'] <= 0.0) {
			throw new RuntimeException(sprintf('The exchange rate typed on line %d must be a positive number.', $number));
		}

		if (trim((string)($line['fxRateReason'] ?? '')) === '') {
			throw new RuntimeException(sprintf('The exchange rate typed on line %d needs a reason.', $number));
		}

	}//end assertValid()


	/**
	 * The typed-rate fields a journal-entry line carries to booking, or none.
	 *
	 * @param array<string,mixed> $line The journal-entry line.
	 *
	 * @return array<string,mixed> `typedFxRate` and `fxRateReason`, or empty when no rate is typed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.2
	 */
	public static function fieldsOf(array $line): array {
		$rate = ($line['fxRate'] ?? null);
		if ($rate === null || $rate === '') {
			return [];
		}

		return ['typedFxRate' => $rate, 'fxRateReason' => (string)($line['fxRateReason'] ?? '')];

	}//end fieldsOf()


	/**
	 * The rate snapshot columns a booked line writes onto its GL line.
	 *
	 * @param array<string,mixed> $line The booked line.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	public static function columnsOf(array $line): array {
		$fx = array_intersect_key((array)($line['fx'] ?? []), array_flip(self::FX_FIELDS));
		return array_filter($fx, static fn (mixed $value): bool => $value !== null);

	}//end columnsOf()
}//end class
