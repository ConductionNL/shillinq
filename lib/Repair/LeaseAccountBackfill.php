<?php

/**
 * Shillinq LeaseAccountBackfill
 *
 * Adds the lease accounts of its chart seed to an administration seeded before they existed.
 *
 * @category Repair
 * @package  OCA\Shillinq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Repair;

use Closure;
use OCP\Migration\IOutput;

/**
 * Adds the missing lease and right-of-use accounts, where the account number is free.
 *
 * The chart an administration was seeded from is the shipped seed its accounts match most; a chart
 * without lease accounts (the BBV seed) adds nothing. A number already in use is left as it is and
 * its role is named in a warning.
 *
 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 */
final class LeaseAccountBackfill {

	/**
	 * Constructor.
	 *
	 * @param IOutput                                   $output The repair-step output.
	 * @param array<string, list<array<string, mixed>>> $seeds  The shipped seeds' accounts by seed file.
	 * @param Closure                                   $save   Saves one new account.
	 */
	public function __construct(
		private readonly IOutput $output,
		private readonly array $seeds,
		private readonly Closure $save,
	) {
	}//end __construct()

	/**
	 * Add the missing lease accounts to every administration among the rows.
	 *
	 * @param list<array<string, mixed>> $rows Every account as read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
	 */
	public function run(array $rows): void {
		foreach (self::byAdministration(rows: $rows) as $administrationId => $accounts) {
			$chart = new AdministrationChart(
				id: (string)$administrationId,
				numbers: array_column($accounts, 'accountNumber'),
				roles: array_column($accounts, 'postingRole')
			);
			foreach (self::leaseAccountsOf(seed: $this->chartSeedOf(accounts: $accounts)) as $lease) {
				$this->place(chart: $chart, lease: $lease);
			}
		}
	}//end run()

	/**
	 * The rows grouped by administration, without the template chart.
	 *
	 * @param list<array<string, mixed>> $rows Every account as read.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private static function byAdministration(array $rows): array {
		$grouped = [];
		foreach ($rows as $account) {
			$id = (string)($account['administrationId'] ?? '');
			if ($id !== '' && $id !== 'template') {
				$grouped[$id][] = $account;
			}
		}

		return $grouped;
	}//end byAdministration()

	/**
	 * Add one lease account unless its role is marked or its number is taken.
	 *
	 * @param AdministrationChart  $chart The administration's chart.
	 * @param array<string, mixed> $lease The seed's lease account.
	 *
	 * @return void
	 */
	private function place(AdministrationChart $chart, array $lease): void {
		if (in_array($lease['postingRole'], $chart->roles, true) === true) {
			return;
		}

		if (in_array($lease['accountNumber'], $chart->numbers, true) === true) {
			$this->output->warning(self::usedNumberMessage(chart: $chart, lease: $lease));
			return;
		}

		($this->save)(['administrationId' => $chart->id] + $lease);
		$this->output->info(self::addedMessage(chart: $chart, lease: $lease));
	}//end place()

	/**
	 * The warning for a role whose account number is used for something else.
	 *
	 * @param AdministrationChart  $chart The administration's chart.
	 * @param array<string, mixed> $lease The seed's lease account.
	 *
	 * @return string
	 */
	private static function usedNumberMessage(AdministrationChart $chart, array $lease): string {
		return sprintf(
			'Shillinq: administration %s uses account number %s for something else, so the %s role is still unmarked; '
			.'mark one of its accounts before the first lease posting.',
			$chart->id,
			$lease['accountNumber'],
			$lease['postingRole']
		);
	}//end usedNumberMessage()

	/**
	 * The upgrade-log line for an account added.
	 *
	 * @param AdministrationChart  $chart The administration's chart.
	 * @param array<string, mixed> $lease The seed's lease account.
	 *
	 * @return string
	 */
	private static function addedMessage(AdministrationChart $chart, array $lease): string {
		return sprintf(
			'Shillinq: account %s %s added to administration %s as the %s account.',
			$lease['accountNumber'],
			$lease['name'],
			$chart->id,
			$lease['postingRole']
		);
	}//end addedMessage()

	/**
	 * The shipped seed an administration's accounts match most, by account number and name.
	 *
	 * @param list<array<string, mixed>> $accounts The administration's accounts.
	 *
	 * @return list<array<string, mixed>> The seed's accounts, none when no seed matches.
	 */
	private function chartSeedOf(array $accounts): array {
		$have = array_flip(array_map(self::identity(...), $accounts));
		$best = [];
		$top  = 0;
		foreach ($this->seeds as $seedAccounts) {
			$matches = count(array_filter($seedAccounts, static fn (array $seed): bool => isset($have[self::identity(account: $seed)])));
			if ($matches > $top) {
				$best = $seedAccounts;
				$top  = $matches;
			}
		}

		return $best;
	}//end chartSeedOf()

	/**
	 * An account's identity in a chart: its number and lower-case name.
	 *
	 * @param array<string, mixed> $account The account.
	 *
	 * @return string
	 */
	private static function identity(array $account): string {
		return ((string)($account['accountNumber'] ?? '') . '|' . mb_strtolower(trim((string)($account['name'] ?? ''))));
	}//end identity()

	/**
	 * The accounts of a seed that carry a lease role, with the number as text.
	 *
	 * @param list<array<string, mixed>> $seed The seed's accounts.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function leaseAccountsOf(array $seed): array {
		$lease = array_filter($seed, static fn (array $account): bool => preg_match('/^(lease|rou)-/', (string)($account['postingRole'] ?? '')) === 1);

		return array_values(array_map(static fn (array $account): array => ['accountNumber' => (string)$account['accountNumber']] + $account, $lease));
	}//end leaseAccountsOf()
}//end class
