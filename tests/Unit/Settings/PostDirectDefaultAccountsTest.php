<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Lifecycle\Action\MaterialiseGlTransactionAction;
use OCA\Shillinq\Service\Asset\ReinvestmentReserves;
use OCA\Shillinq\Service\Ledger\ChartRoleAccounts;
use OCA\Shillinq\Service\Payout\CaptureBookingService;
use OCA\Shillinq\Service\Payout\PayoutPostingRule;
use PHPUnit\Framework\TestCase;

/**
 * The default account numbers the `postDirect` callers fall back on, against the shipped chart.
 *
 * On the booking-journal path an account number that no ledger account carries, or that two
 * carry, is refused (`AccountLedgers`). Before `postDirect` switches to that path (task 8.6c),
 * every default a caller posts to when nothing is configured must be carried by exactly one
 * account of the chart the defaults are taken from. This test lists the defaults that are not,
 * so a new unknown default fails it and fixing a known one is a visible change.
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
 */
final class PostDirectDefaultAccountsTest extends TestCase {

	/**
	 * Every default account number of a `postDirect` caller, keyed by where it comes from.
	 *
	 * @return array<string,string>
	 */
	private static function defaults(): array {
		$defaults = [];
		foreach (MaterialiseGlTransactionAction::DEFAULT_ACCOUNTS as $key => $number) {
			$defaults['MaterialiseGlTransactionAction '.$key] = $number;
		}

		foreach (PayoutPostingRule::DEFAULT_ACCOUNTS as $role => $number) {
			$defaults['PayoutPostingRule '.$role] = $number;
		}

		$defaults['CaptureBookingService debtors']      = CaptureBookingService::DEFAULT_DEBTORS_ACCOUNT;
		$defaults['ReinvestmentReserves reserve']        = ReinvestmentReserves::DEFAULT_RESERVE_ACCOUNT;

		return $defaults;

	}//end defaults()

	/**
	 * How many accounts of a shipped chart carry each account number.
	 *
	 * @param string $chart The seed file name.
	 *
	 * @return array<string,int>
	 */
	private static function numbersOf(string $chart): array {
		$path = dirname(__DIR__, 3).'/lib/Settings/seeds/'.$chart;
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		$counts = [];
		foreach ($data['accounts'] as $account) {
			$number          = (string) ($account['accountNumber'] ?? '');
			$counts[$number] = (($counts[$number] ?? 0) + 1);
		}

		return $counts;

	}//end numbersOf()

	/**
	 * The shipped RGS MKB chart carries every default exactly once, except the reinvestment
	 * reserve 0640, which no shipped chart carries. Since task 8.6c3 an administration seeded from
 * the chart books its reserve on its own marked account (3150) instead of this default.
	 *
	 * @return void
	 */
	public function testTheMkbChartCarriesEveryDefaultButTheReserve(): void {
		$counts = self::numbersOf(chart: 'rgs-3.5-mkb.json');

		$notOnce = [];
		foreach (self::defaults() as $source => $number) {
			if (($counts[$number] ?? 0) !== 1) {
				$notOnce[$source] = $number;
			}
		}

		self::assertSame(expected: ['ReinvestmentReserves reserve' => '0640'], actual: $notOnce);

	}//end testTheMkbChartCarriesEveryDefaultButTheReserve()

	/**
	 * The ZZP chart books input VAT on 1210 and has no advances account, so the defaults
	 * 1230 and 2310 would be refused there, as would bank costs 4720. Since task 8.6c3 these
 * defaults apply only to an administration whose accounts carry no posting role; a ZZP
 * administration books on its own marked accounts (testTheZzpChartMarksItsOwnRoleAccounts).
	 *
	 * @return void
	 */
	public function testTheZzpChartLacksTheInputVatAdvancesAndFeesDefaults(): void {
		$counts = self::numbersOf(chart: 'rgs-3.5-zzp.json');

		$missing = [];
		foreach (self::defaults() as $source => $number) {
			if (($counts[$number] ?? 0) === 0) {
				$missing[] = $number;
			}
		}

		sort($missing);
		self::assertSame(expected: ['0640', '1230', '2310', '4720'], actual: $missing);
		self::assertSame(expected: 1, actual: ($counts['1210'] ?? 0));

	}//end testTheZzpChartLacksTheInputVatAdvancesAndFeesDefaults()

	/**
	 * No shipped chart carries an account number twice, so a default is never ambiguous.
	 *
	 * @return void
	 */
	public function testNoShippedChartCarriesANumberTwice(): void {
		foreach (['rgs-3.5-mkb.json', 'rgs-3.5-zzp.json', 'rgs-bbv.json'] as $chart) {
			$shared = array_keys(array_filter(self::numbersOf(chart: $chart), static fn (int $count): bool => $count > 1));
			self::assertSame(expected: [], actual: $shared, message: $chart);
		}

	}//end testNoShippedChartCarriesANumberTwice()

	/**
	 * The ZZP chart marks its own account for every role whose MKB default it lacks (task 8.6c3).
	 *
	 * @return void
	 */
	public function testTheZzpChartMarksItsOwnRoleAccounts(): void {
		$data  = json_decode((string) file_get_contents(__DIR__.'/../../../lib/Settings/seeds/rgs-3.5-zzp.json'), true);
		$marks = [];
		foreach ($data['accounts'] as $account) {
			if (isset($account['postingRole']) === true) {
				$marks[$account['postingRole']] = $account['accountNumber'];
			}
		}

		self::assertSame(expected: '1210', actual: ($marks['input-vat'] ?? null));
		self::assertSame(expected: '2210', actual: ($marks['advances'] ?? null));
		self::assertSame(expected: '4710', actual: ($marks['bank-fees'] ?? null));
		self::assertSame(expected: '3040', actual: ($marks['reinvestment-reserve'] ?? null));

	}//end testTheZzpChartMarksItsOwnRoleAccounts()

	/**
	 * Every role a shipped chart marks resolves to an account number that chart carries exactly
	 * once, so `postDirect` on the booking journal (task 8.6c5) never refuses a role account of a
	 * seeded administration. A role the chart does not mark is not booked on a default: it is
	 * refused naming the role (`ChartRoleAccounts`), before the posting. The BBV chart marks bank,
	 * receivables, payables and input VAT (the BCF claim); its other roles have no clearly fitting account and
	 * are listed here so marking one is visible, each with its reason in the seed.
	 * The IFRS 16 lease roles are among them: the BBV does not apply IFRS 16.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function testEveryMarkedRoleIsCarriedOnceByItsChart(): void {
		$unmarked = [];
		foreach (['rgs-3.5-mkb.json', 'rgs-3.5-zzp.json', 'rgs-bbv.json'] as $chart) {
			$path   = dirname(__DIR__, 3).'/lib/Settings/seeds/'.$chart;
			$data   = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
			$counts = self::numbersOf(chart: $chart);
			$marks  = ChartRoleAccounts::marksOf(accounts: $data['accounts']);

			self::assertNotSame(expected: [], actual: $marks, message: $chart.' marks no role, so its administrations would book on the defaults.');
			foreach ($marks as $role => $number) {
				self::assertSame(expected: 1, actual: ($counts[$number] ?? 0), message: $chart.' '.$role.' '.$number);
			}

			$missing = array_values(array_diff(array_keys(ChartRoleAccounts::DEFAULTS), array_keys($marks)));
			sort($missing);
			$unmarked[$chart] = $missing;
		}

		self::assertSame(
			expected: [
				'rgs-3.5-mkb.json' => [],
				'rgs-3.5-zzp.json' => [],
				'rgs-bbv.json'     => [
					'advances',
					'bank-fees',
					'lease-liability-current',
					'lease-liability-noncurrent',
					'lease-modification-gain-loss',
					'lease-restoration-obligation',
					'opening-retained-earnings',
					'output-vat',
					'reinvestment-reserve',
					'revenue',
					'rou-IT',
					'rou-other',
					'rou-real-estate',
					'rou-vehicles',
				],
			],
			actual: $unmarked
		);

	}//end testEveryMarkedRoleIsCarriedOnceByItsChart()

	/**
	 * The BBV chart marks the BCF claim as input VAT, and every role it leaves unmarked says why in the seed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/ledger-booking-types/tasks.md#task-8
	 */
	public function testTheBbvChartMarksInputVatAndExplainsEveryUnmarkedRole(): void {
		$path = dirname(__DIR__, 3).'/lib/Settings/seeds/rgs-bbv.json';
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$marks = ChartRoleAccounts::marksOf(accounts: $data['accounts']);
		$unmarked = array_values(array_diff(array_keys(ChartRoleAccounts::DEFAULTS), array_keys($marks)));
		$reasons = $data['_meta']['unmarkedPostingRoles'];

		self::assertSame(expected: '1150', actual: $marks['input-vat']);
		self::assertEqualsCanonicalizing(expected: $unmarked, actual: array_keys($reasons));
		foreach ($reasons as $role => $reason) {
			self::assertNotSame(expected: '', actual: trim((string) $reason), message: $role.' has no reason in the seed.');
		}

	}//end testTheBbvChartMarksInputVatAndExplainsEveryUnmarkedRole()

}//end class
