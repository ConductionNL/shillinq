<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Posting Line Balance
 *
 * The line rules of a general-ledger posting for MaterialiseGlTransactionAction:
 * zero lines drop out, a negative amount moves to the other side, and a posting
 * whose debits and credits differ is refused before anything is written.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle\Action;

use OCA\Shillinq\Support\Cents;
use RuntimeException;

/**
 * Normalises and checks the lines of one posting.
 *
 * @spec exclude helper split out of MaterialiseGlTransactionAction; exercised through it
 */
final class PostingLineBalance {

	/**
	 * The side a negative amount moves to.
	 */
	private const OPPOSITE_SIDE = [
		'debit' => 'credit',
		'credit' => 'debit',
	];

	/**
	 * Drop zero lines and turn a negative amount into a positive one on the
	 * other side, so every written GLLine carries a positive amount.
	 *
	 * @param list<array<string,mixed>> $lines The mapped lines.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function normalise(array $lines): array {
		$out = [];
		foreach ($lines as $line) {
			$cents = (int)$line['cents'];
			if ($cents === 0) {
				continue;
			}

			if (in_array($line['side'], ['debit', 'credit'], true) === false) {
				throw new RuntimeException(sprintf('A posting line has side "%s"; it must be debit or credit.', (string)$line['side']));
			}

			if ((string)$line['accountNumber'] === '') {
				throw new RuntimeException('A posting line has no account number.');
			}

			if ($cents < 0) {
				$line['side'] = self::OPPOSITE_SIDE[$line['side']];
				$cents = -$cents;
			}

			$line['cents'] = $cents;
			$out[] = $line;
		}

		return $out;
	}//end normalise()

	/**
	 * Refuse a posting whose debits and credits differ, or that is empty.
	 *
	 * @param list<array<string,mixed>> $lines The normalised lines.
	 * @param string $label What is being posted, for the message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the posting does not balance.
	 */
	public static function assertBalanced(array $lines, string $label): void {
		$debit = 0;
		$credit = 0;
		foreach ($lines as $line) {
			if ($line['side'] === 'debit') {
				$debit += (int)$line['cents'];
				continue;
			}

			$credit += (int)$line['cents'];
		}

		if ($debit === 0 || $debit !== $credit) {
			throw new RuntimeException(
				sprintf(
					'%s is not balanced and was not posted: debit %.2f, credit %.2f.',
					$label,
					($debit / 100),
					($credit / 100)
				)
			);
		}
	}//end assertBalanced()

	/**
	 * Refuse when the base amounts no longer balance after rounding, naming the difference.
	 *
	 * @param array<int,array<string,mixed>> $lines The lines in base cents.
	 * @param string                         $label The posting's description.
	 * @param string                         $base  The administration's base currency.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When debit and credit differ.
	 *
	 * @spec openspec/changes/archive/2026-11-24-banking-fx-at-booking/tasks.md#task-2.1
	 */
	public static function assertBalancedInBase(array $lines, string $label, string $base): void {
		$debit  = 0;
		$credit = 0;
		foreach ($lines as $line) {
			if ($line['side'] === 'debit') {
				$debit += (int)$line['cents'];
				continue;
			}

			$credit += (int)$line['cents'];
		}

		if ($debit !== $credit) {
			throw new RuntimeException(
				sprintf(
					'%s does not balance in %s after booking at the exchange rate: debit %.2f, credit %.2f, difference %.2f. '
					. 'Type the rate on the lines or correct the amounts.',
					$label,
					$base,
					($debit / 100),
					($credit / 100),
					(abs($debit - $credit) / 100)
				)
			);
		}

	}//end assertBalancedInBase()

	/**
	 * An amount in euros as integer cents.
	 *
	 * @param mixed $amount The amount.
	 *
	 * @return int
	 */
	public static function cents(mixed $amount): int {
		if (is_numeric($amount) === false) {
			return 0;
		}

		return Cents::fromEuros(amount: $amount);
	}//end cents()
}//end class
