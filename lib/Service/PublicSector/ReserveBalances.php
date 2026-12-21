<?php

/**
 * Reserve Balances
 *
 * A reserve's balances follow from its mutations
 * (public-sector-reserves-and-interest, REQ-PSRI-001, REQ-PSRI-002): the
 * opening balance of its opening year, then per year the additions and the
 * withdrawals, each year's opening being the previous year's closing. The
 * multi-year overview lists that chain per reserve for a year and the four
 * years after it, marks a year that counts planned mutations, and flags a
 * closing balance under the reserve's floor or over its ceiling. Realising a
 * mutation books it: additions debit the result account and credit the
 * reserve account, withdrawals the other way round. Amounts are euros,
 * summed in cents.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\PublicSector
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\PublicSector;

use DomainException;
use OCA\Shillinq\Kernel\Contracts\ReserveBalancesInterface;
use OCA\Shillinq\Support\Cents;

/**
 * Balances, the multi-year overview and the booking of reserve mutations.
 *
 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
 */
class ReserveBalances implements ReserveBalancesInterface {
	/**
	 * How many years the overview shows: the year asked for and four ahead.
	 *
	 * @var integer
	 */
	public const OVERVIEW_YEARS = 5;

	/**
	 * Constructor.
	 *
	 * @param PublicSectorRecords $records Reserves, mutations and journals.
	 */
	public function __construct(
		private readonly PublicSectorRecords $records,
	) {
	}//end __construct()

	/**
	 * The multi-year overview of an administration's reserves.
	 *
	 * @param string $administrationId The administration.
	 * @param int    $fromYear         The first year shown.
	 *
	 * @return array{fromYear:int,rows:list<array<string,mixed>>}
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function overview(string $administrationId, int $fromYear): array {
		$mutations = $this->mutationsByReserve(administrationId: $administrationId);
		$rows = [];
		foreach ($this->records->records(schema: 'Reserve', filters: ['administrationId' => $administrationId]) as $reserve) {
			$own = [];
			foreach (self::keysOf(reserve: $reserve) as $key) {
				$own = array_merge($own, ($mutations[$key] ?? []));
			}

			foreach ($this->chain(reserve: $reserve, mutations: $own, fromYear: $fromYear) as $row) {
				$rows[] = $row;
			}
		}

		return ['fromYear' => $fromYear, 'rows' => $rows];

	}//end overview()

	/**
	 * The administration's reserve mutations, grouped by reserve key.
	 *
	 * @param string $administrationId The administration.
	 *
	 * @return array<string,list<array<string,mixed>>>
	 */
	private function mutationsByReserve(string $administrationId): array {
		$mutations = [];
		foreach ($this->records->records(schema: 'ReserveMutation', filters: ['administrationId' => $administrationId]) as $mutation) {
			$mutations[(string)($mutation['reserveId'] ?? '')][] = $mutation;
		}

		return $mutations;
	}//end mutationsByReserve()

	/**
	 * One reserve's years from the first year shown, opening to closing.
	 *
	 * @param array<string,mixed>       $reserve   The reserve.
	 * @param list<array<string,mixed>> $mutations Its mutations, planned and realised.
	 * @param int                       $fromYear  The first year shown.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function chain(array $reserve, array $mutations, int $fromYear): array {
		$opening = $this->opening(reserve: $reserve);
		$startYear = min($opening['year'], $fromYear);
		$balance = 0;
		$lastYear = ($fromYear + self::OVERVIEW_YEARS - 1);
		$rows = [];
		for ($year = $startYear; $year <= $lastYear; $year++) {
			// Before its opening year the reserve holds nothing; that year starts from its opening balance.
			if ($year === $opening['year']) {
				$balance = self::cents(amount: $opening['amount']);
			}

			$sums = self::sums(mutations: $mutations, year: $year, realisedOnly: false);
			$closing = ($balance + $sums['additions'] - $sums['withdrawals']);
			if ($year >= $fromYear) {
				$rows[] = $this->yearRow(reserve: $reserve, span: ['year' => $year, 'opening' => $balance], sums: $sums);
			}

			$balance = $closing;
		}

		return $rows;

	}//end chain()

	/**
	 * One reserve year, opening to closing, with its floor and ceiling signals.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 * @param array<string,int>  $span    Keys: year, opening (the opening balance in cents).
	 * @param array<string,mixed> $sums    The year's additions, withdrawals (cents) and planned flag.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	private function yearRow(array $reserve, array $span, array $sums): array {
		$year    = $span['year'];
		$balance = $span['opening'];
		$closing = ($balance + $sums['additions'] - $sums['withdrawals']);

		return [
			'reserveId'    => (string)($reserve['id'] ?? ''),
			'reserveName'  => (string)($reserve['name'] ?? ''),
			'year'         => $year,
			'opening'      => ($balance / 100),
			'additions'    => ($sums['additions'] / 100),
			'withdrawals'  => ($sums['withdrawals'] / 100),
			'closing'      => ($closing / 100),
			'planned'      => $sums['planned'],
			'belowFloor'   => (isset($reserve['floorCents']) === true && $closing < (int)$reserve['floorCents']),
			'aboveCeiling' => (isset($reserve['plafondCents']) === true && $closing > (int)$reserve['plafondCents']),
		];
	}//end yearRow()

	/**
	 * A reserve's realised balance on 1 January of a year.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 * @param int                 $year    The year.
	 *
	 * @return float Euros.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function balanceOnFirstJanuary(array $reserve, int $year): float {
		$opening = $this->opening(reserve: $reserve);
		if ($year < $opening['year']) {
			return 0.0;
		}

		$mutations = $this->mutationsOf(reserve: $reserve);
		$balance = self::cents(amount: $opening['amount']);
		for ($past = $opening['year']; $past < $year; $past++) {
			$sums = self::sums(mutations: $mutations, year: $past, realisedOnly: true);
			$balance += ($sums['additions'] - $sums['withdrawals']);
		}

		return ($balance / 100);

	}//end balanceOnFirstJanuary()

	/**
	 * Book a mutation that is being realised and answer it with its journal entry.
	 *
	 * @param array<string,mixed> $mutation The mutation, status realised.
	 *
	 * @return array<string,mixed> The mutation with journalEntryId.
	 *
	 * @throws DomainException When the reserve or its accounts are missing, or the amount is not positive.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function realise(array $mutation): array {
		if ((string)($mutation['journalEntryId'] ?? '') !== '') {
			return $mutation;
		}

		$reserve = $this->records->find(schema: 'Reserve', id: (string)($mutation['reserveId'] ?? ''));
		if ($reserve === null) {
			throw new DomainException('The reserve of this mutation does not exist.');
		}

		$mutation['journalEntryId'] = $this->records->postJournal(journal: $this->journalFor(mutation: $mutation, reserve: $reserve));
		if ((string)($mutation['reserveName'] ?? '') === '') {
			$mutation['reserveName'] = (string)($reserve['name'] ?? '');
		}

		return $mutation;

	}//end realise()

	/**
	 * The balanced journal entry that books a mutation.
	 *
	 * @param array<string,mixed> $mutation The mutation.
	 * @param array<string,mixed> $reserve  Its reserve.
	 *
	 * @return array<string,mixed> The JournalEntry payload in state draft.
	 *
	 * @throws DomainException When an account is missing or the amount is not positive.
	 *
	 * @spec openspec/specs/bookkeeping-programmabegroting/spec.md
	 */
	public function journalFor(array $mutation, array $reserve): array {
		$this->assertReserveAccounts(reserve: $reserve);
		// Refuses a mutation without a positive amount before anything is built.
		self::positiveAmount(mutation: $mutation);
		$description = self::mutationDescription(mutation: $mutation, reserve: $reserve);
		$key = (string)($mutation['id'] ?? ($mutation['@self']['slug'] ?? $description));

		return [
			'journalNumber'    => 'RES-' . substr(hash('sha256', $key), 0, 12),
			'entryDate'        => self::entryDate(year: (int)($mutation['year'] ?? 0)),
			'description'      => $description,
			'lines'            => self::mutationLines(mutation: $mutation, reserve: $reserve),
			'journalType'      => 'manual',
			'approvalState'    => 'not-required',
			'administrationId' => (string)($mutation['administrationId'] ?? ($reserve['administrationId'] ?? '')),
			'state'            => 'draft',
		];

	}//end journalFor()

	/**
	 * Refuse a reserve without its balance account or its result account.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 *
	 * @return void
	 *
	 * @throws DomainException When either account is missing.
	 */
	private function assertReserveAccounts(array $reserve): void {
		$reserveAccount = trim((string)($reserve['balanceAccountNumber'] ?? ''));
		$resultAccount = trim((string)($reserve['resultAccountNumber'] ?? ''));
		if ($reserveAccount === '' || $resultAccount === '') {
			throw new DomainException('Enter the reserve account and the result account on the reserve first.');
		}

	}//end assertReserveAccounts()

	/**
	 * The mutation's amount rounded to cents, which must be more than zero.
	 *
	 * @param array<string,mixed> $mutation The mutation.
	 *
	 * @return float
	 *
	 * @throws DomainException When the amount is not positive.
	 */
	private static function positiveAmount(array $mutation): float {
		$amount = round((float)($mutation['amount'] ?? 0), 2);
		if ($amount <= 0) {
			throw new DomainException('The amount of a mutation must be more than zero.');
		}

		return $amount;

	}//end positiveAmount()

	/**
	 * "Toevoeging" or "Onttrekking", the year and the reserve, with the council resolution when known.
	 *
	 * @param array<string,mixed> $mutation The mutation.
	 * @param array<string,mixed> $reserve  Its reserve.
	 *
	 * @return string
	 */
	private static function mutationDescription(array $mutation, array $reserve): string {
		$label = 'Toevoeging';
		if (self::isWithdrawal(mutation: $mutation) === true) {
			$label = 'Onttrekking';
		}

		$description = sprintf('%s %d: %s', $label, (int)($mutation['year'] ?? 0), (string)($reserve['name'] ?? ''));
		$resolution = trim((string)($mutation['councilResolution'] ?? ''));
		if ($resolution !== '') {
			$description .= ' (raadsbesluit ' . $resolution . ')';
		}

		return $description;

	}//end mutationDescription()

	/**
	 * The result line and the reserve line: an addition credits the reserve,
	 * a withdrawal debits it.
	 *
	 * @param array<string,mixed> $mutation The mutation, already checked.
	 * @param array<string,mixed> $reserve  Its reserve, already checked.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function mutationLines(array $mutation, array $reserve): array {
		$amount = round((float)($mutation['amount'] ?? 0), 2);
		$description = self::mutationDescription(mutation: $mutation, reserve: $reserve);
		$reserveSide = 'credit';
		$resultSide = 'debit';
		if (self::isWithdrawal(mutation: $mutation) === true) {
			$reserveSide = 'debit';
			$resultSide = 'credit';
		}

		$resultAccount = trim((string)($reserve['resultAccountNumber'] ?? ''));
		$reserveAccount = trim((string)($reserve['balanceAccountNumber'] ?? ''));

		return [
			['accountNumber' => $resultAccount, 'side' => $resultSide, 'amount' => $amount, 'description' => $description],
			['accountNumber' => $reserveAccount, 'side' => $reserveSide, 'amount' => $amount, 'description' => $description],
		];

	}//end mutationLines()

	/**
	 * Whether a mutation is a withdrawal (else an addition).
	 *
	 * @param array<string,mixed> $mutation The mutation.
	 *
	 * @return bool
	 */
	private static function isWithdrawal(array $mutation): bool {
		return (string)($mutation['kind'] ?? 'addition') === 'withdrawal';

	}//end isWithdrawal()

	/**
	 * The year and amount a reserve's balances start from.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 *
	 * @return array{year:int,amount:float}
	 */
	private function opening(array $reserve): array {
		$year = (int)($reserve['openingBalanceYear'] ?? 0);
		if ($year <= 0) {
			$year = (int)gmdate('Y');
		}

		$amount = $reserve['openingBalance'] ?? null;
		if ($amount === null && isset($reserve['balanceYearStartCents']) === true) {
			$amount = ((int)$reserve['balanceYearStartCents'] / 100);
		}

		return ['year' => $year, 'amount' => (float)($amount ?? 0)];

	}//end opening()

	/**
	 * A reserve's mutations, found by its id and by its slug.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function mutationsOf(array $reserve): array {
		$mutations = [];
		foreach (self::keysOf(reserve: $reserve) as $key) {
			foreach ($this->records->records(schema: 'ReserveMutation', filters: ['reserveId' => $key]) as $mutation) {
				$mutations[] = $mutation;
			}
		}

		return $mutations;

	}//end mutationsOf()

	/**
	 * The keys a mutation may name its reserve by: its id and its slug.
	 *
	 * @param array<string,mixed> $reserve The reserve.
	 *
	 * @return list<string>
	 */
	private static function keysOf(array $reserve): array {
		return array_values(array_unique(array_filter([(string)($reserve['id'] ?? ''), (string)($reserve['@self']['slug'] ?? '')])));

	}//end keysOf()

	/**
	 * Additions and withdrawals of one year, in cents.
	 *
	 * @param list<array<string,mixed>> $mutations    The mutations.
	 * @param int                       $year         The year.
	 * @param bool                      $realisedOnly Whether planned mutations are left out.
	 *
	 * @return array{additions:int,withdrawals:int,planned:bool}
	 */
	private static function sums(array $mutations, int $year, bool $realisedOnly): array {
		$sums = ['additions' => 0, 'withdrawals' => 0, 'planned' => false];
		foreach ($mutations as $mutation) {
			$realised = (($mutation['status'] ?? 'planned') === 'realised');
			if ((int)($mutation['year'] ?? 0) !== $year || ($realisedOnly === true && $realised === false)) {
				continue;
			}

			$key = self::sumKey(mutation: $mutation);
			$sums[$key] += self::cents(amount: (float)($mutation['amount'] ?? 0));
			$sums['planned'] = ($sums['planned'] || $realised === false);
		}

		return $sums;

	}//end sums()

	/**
	 * The sums bucket a mutation counts into.
	 *
	 * @param array<string,mixed> $mutation The mutation.
	 *
	 * @return 'additions'|'withdrawals'
	 */
	private static function sumKey(array $mutation): string {
		if (($mutation['kind'] ?? '') === 'withdrawal') {
			return 'withdrawals';
		}

		return 'additions';
	}//end sumKey()

	/**
	 * Euros to whole cents.
	 *
	 * @param float $amount Euros.
	 *
	 * @return int
	 */
	private static function cents(float $amount): int {
		return Cents::fromEuros(amount: $amount);

	}//end cents()

	/**
	 * The booking date of a mutation: today within its year, else the year's last day.
	 *
	 * @param int $year The mutation's year.
	 *
	 * @return string
	 */
	private static function entryDate(int $year): string {
		if ($year <= 0 || $year === (int)gmdate('Y')) {
			return gmdate('Y-m-d');
		}

		return sprintf('%04d-12-31', $year);

	}//end entryDate()
}//end class
