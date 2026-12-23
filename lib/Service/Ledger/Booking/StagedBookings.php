<?php

/**
 * Shillinq StagedBookings
 *
 * Turns the staged transactions that carry a booking into balanced journal entries (REQ-LBT-007).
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
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\Ledger\Booking;

use DomainException;
use InvalidArgumentException;

/**
 * The staged transactions with a `booking` block, as journal entries in the register's line shape.
 *
 * A transaction without a booking is left alone: it is booked the way it was before.
 * A booking that does not balance, uses a VAT code that cannot book, or names a ledger
 * that has no account is a finding, never forced into an entry.
 *
 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
 */
final class StagedBookings {

	/**
	 * Hold the journal and the account number of each ledger.
	 *
	 * @param BookingJournal        $journal  Turns a booking into balanced lines.
	 * @param array<string,string>  $accounts Account number by ledger identity.
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function __construct(
		private readonly BookingJournal $journal,
		private readonly array $accounts,
	) {
	}//end __construct()

	/**
	 * The entries and findings of every staged transaction that carries a booking.
	 *
	 * @param array<string,mixed> $staging The staged payload.
	 *
	 * @return array{entries:list<array<string,mixed>>,findings:list<array<string,mixed>>}
	 *
	 * @spec openspec/changes/ledger-booking-types/specs/bookkeeping-journal-entries/spec.md
	 */
	public function entries(array $staging): array {
		$result = ['entries' => [], 'findings' => []];
		foreach (self::bookedTransactions(staging: $staging) as $transaction) {
			$result = $this->withTransaction(result: $result, transaction: $transaction);
		}

		return $result;
	}//end entries()

	/**
	 * The staged transactions that carry a booking block.
	 *
	 * @param array<string,mixed> $staging The staged payload.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function bookedTransactions(array $staging): array {
		$booked = [];
		foreach ((array) ($staging['journals'] ?? []) as $journal) {
			foreach ((array) ($journal['transactions'] ?? []) as $transaction) {
				if (is_array($transaction) === true && is_array($transaction['booking'] ?? null) === true) {
					$booked[] = $transaction;
				}
			}
		}

		return $booked;
	}//end bookedTransactions()

	/**
	 * The result with one transaction added, as an entry or as a finding.
	 *
	 * @param array{entries:list<array<string,mixed>>,findings:list<array<string,mixed>>} $result      The result so far.
	 * @param array<string,mixed>                                                         $transaction The staged transaction.
	 *
	 * @return array{entries:list<array<string,mixed>>,findings:list<array<string,mixed>>}
	 */
	private function withTransaction(array $result, array $transaction): array {
		try {
			$result['entries'][] = $this->entry(transaction: $transaction);
		} catch (UnbalancedJournalException $e) {
			$result['findings'][] = self::finding(code: 'unbalanced-mutation', context: ['transaction' => $transaction, 'message' => $e->getMessage()]);
		} catch (InvalidArgumentException | DomainException $e) {
			$result['findings'][] = self::finding(code: 'booking-not-bookable', context: ['transaction' => $transaction, 'message' => $e->getMessage()]);
		}

		return $result;
	}//end withTransaction()

	/**
	 * One staged transaction as an entry: its header and its balanced lines.
	 *
	 * @param array<string,mixed> $transaction The staged transaction.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws UnbalancedJournalException When the booking does not balance.
	 * @throws InvalidArgumentException   When a line names a VAT code that is not configured.
	 * @throws DomainException            When a ledger has no account number.
	 */
	private function entry(array $transaction): array {
		$lines = [];
		foreach ($this->journal->lines(booking: (array) $transaction['booking']) as $line) {
			$lines[] = $this->registerLine(line: $line, transaction: $transaction);
		}

		return [
			'transactionId' => (string) ($transaction['transactionId'] ?? ''),
			'entryDate'     => substr((string) ($transaction['date'] ?? ''), 0, 10),
			'description'   => (string) ($transaction['description'] ?? ''),
			'sourceRef'     => (string) ($transaction['sourceRef'] ?? ''),
			'hash'          => (string) ($transaction['hash'] ?? ''),
			'lines'         => $lines,
		];
	}//end entry()

	/**
	 * A balanced line in the register's shape: the ledger by identity, its account for display, the amount in units.
	 *
	 * @param array{ledgerId:string,side:string,amount:int} $line        The balanced line in cents.
	 * @param array<string,mixed>                           $transaction The staged transaction.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws DomainException When the ledger has no account number.
	 */
	private function registerLine(array $line, array $transaction): array {
		$account = ($this->accounts[$line['ledgerId']] ?? '');
		if ($account === '') {
			throw new DomainException(message: sprintf('The ledger %s has no account.', $line['ledgerId']));
		}

		return [
			'ledgerId'      => $line['ledgerId'],
			'accountNumber' => $account,
			'side'          => $line['side'],
			'amount'        => round(num: ($line['amount'] / 100), precision: 2),
			'description'   => (string) ($transaction['description'] ?? ''),
		];
	}//end registerLine()

	/**
	 * A warning finding about one transaction.
	 *
	 * @param string              $code    The finding code.
	 * @param array<string,mixed> $context The transaction and the reason.
	 *
	 * @return array<string,mixed>
	 */
	private static function finding(string $code, array $context): array {
		return [
			'severity' => 'warning',
			'code'     => $code,
			'message'  => (string) $context['message'],
			'context'  => [
				'transactionId' => (string) ($context['transaction']['transactionId'] ?? ''),
				'sourceRef'     => (string) ($context['transaction']['sourceRef'] ?? ''),
			],
		];
	}//end finding()
}//end class
