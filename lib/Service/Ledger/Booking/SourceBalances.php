<?php

/**
 * Shillinq SourceBalances
 *
 * A source's balances by ledger code, keyed by ledger identity for the reconciliation (task 7.2, design D4).
 *
 * @category Service
 * @package  OCA\Shillinq\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

/**
 * Joins balances answered by code onto the ledgers read from the same source.
 *
 * A code that one ledger carries becomes that ledger's balance. A code that more than
 * one ledger carries cannot be split by code: its balance goes to the first ledger and a
 * `balance-code-not-unique` finding names every ledger with that code, so their rows are
 * explained, not silently matched. A code no ledger carries is kept under `code:<code>`
 * with a `balance-ledger-unknown` finding. Balances are in cents, debit positive.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class SourceBalances {

	/**
	 * The source rows LedgerYearReconciliation reads, and the findings of the codes that do not name one ledger.
	 *
	 * @param list<array<string,mixed>>                          $ledgers The source's ledgers, with `code` and `sourceRef`.
	 * @param array{year:int|string,balances:array<string,mixed>} $period  The year and the balance of each code.
	 *
	 * @return array{source:list<array{ledgerId:string,year:string,balance:int}>,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function byIdentity(array $ledgers, array $period): array {
		$identities = self::identitiesByCode(ledgers: $ledgers);
		$result     = ['source' => [], 'findings' => []];
		foreach ($period['balances'] as $code => $balance) {
			$named = ($identities[(string) $code] ?? []);
			$result['source'][] = [
				'ledgerId' => ($named[0] ?? ('code:' . $code)),
				'year'     => (string) $period['year'],
				'balance'  => (int) round(num: ((float) $balance * 100)),
			];
			array_push($result['findings'], ...self::findings(code: (string) $code, named: $named));
		}

		return $result;
	}//end byIdentity()

	/**
	 * The source rows and findings of one year's answer: its items when it has them, else its balances by code.
	 *
	 * An item that names its ledger (`ledgerRef`) is that ledger's balance, with no finding. The items
	 * without one are summed per code and joined like byIdentity, so a shared code keeps every balance.
	 *
	 * @param list<array<string,mixed>>                                                   $ledgers The source's ledgers.
	 * @param array{year:int|string,balances:array<string,mixed>,items:list<array<string,mixed>>} $period The year's answer.
	 *
	 * @return array{source:list<array{ledgerId:string,year:string,balance:int}>,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public static function fromAnswer(array $ledgers, array $period): array {
		if ($period['items'] === []) {
			return self::byIdentity(ledgers: $ledgers, period: $period);
		}

		$split  = self::splitItems(items: $period['items'], year: (string) $period['year']);
		$joined = self::byIdentity(ledgers: $ledgers, period: ['year' => $period['year'], 'balances' => $split['byCode']]);

		return ['source' => array_merge($split['named'], $joined['source']), 'findings' => $joined['findings']];
	}//end fromAnswer()

	/**
	 * The items that name their ledger as source rows, and the others summed per code.
	 *
	 * @param list<array<string,mixed>> $items The year's items.
	 * @param string                    $year  The year.
	 *
	 * @return array{named:list<array{ledgerId:string,year:string,balance:int}>,byCode:array<string,float>}
	 */
	private static function splitItems(array $items, string $year): array {
		$split = ['named' => [], 'byCode' => []];
		foreach ($items as $item) {
			$ref = (string) ($item['ledgerRef'] ?? '');
			if ($ref !== '') {
				$split['named'][] = ['ledgerId' => $ref, 'year' => $year, 'balance' => (int) round(num: ((float) ($item['balance'] ?? 0) * 100))];
				continue;
			}

			$code                   = (string) ($item['code'] ?? '');
			$split['byCode'][$code] = (($split['byCode'][$code] ?? 0.0) + (float) ($item['balance'] ?? 0));
		}

		return $split;
	}//end splitItems()

	/**
	 * The ledger identities that carry each code, in read order.
	 *
	 * @param list<array<string,mixed>> $ledgers The source's ledgers.
	 *
	 * @return array<string,list<string>>
	 */
	private static function identitiesByCode(array $ledgers): array {
		$identities = [];
		foreach ($ledgers as $ledger) {
			$identity = (string) ($ledger['sourceRef'] ?? '');
			if ($identity !== '') {
				$identities[(string) ($ledger['code'] ?? '')][] = $identity;
			}
		}

		return $identities;
	}//end identitiesByCode()

	/**
	 * The finding of a code that names no ledger or more than one; none for exactly one.
	 *
	 * @param string       $code  The balance's ledger code.
	 * @param list<string> $named The ledger identities with that code.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function findings(string $code, array $named): array {
		if (count($named) === 1) {
			return [];
		}

		if ($named === []) {
			$message = sprintf('The source has a balance on code %s, but no ledger with that code was read.', $code);
			return [['severity' => 'warning', 'code' => 'balance-ledger-unknown', 'message' => $message, 'context' => ['ledgerId' => 'code:' . $code]]];
		}

		$message = sprintf('The source answers one balance for code %s, which %d ledgers carry.', $code, count($named));
		return [['severity' => 'warning', 'code' => 'balance-code-not-unique', 'message' => $message, 'context' => ['ledgers' => $named]]];
	}//end findings()
}//end class
