<?php

/**
 * The trial balance's opening column, first period and the period after it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-trial-balance/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\TrialBalanceCalculator;
use OCA\Shillinq\Service\TrialBalanceService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The opening of a first period is zero; a later period opens on the prior closing.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\TrialBalanceService::class)]
#[UsesClass(\OCA\Shillinq\Service\TrialBalanceCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(ObjectRows::class)]
final class TrialBalanceOpeningScenariosTest extends TestCase {

	/**
	 * A first period opens at zero, and its closing is its movement.
	 *
	 * @spec openspec/specs/bookkeeping-trial-balance/spec.md#scenario-first-period-of-an-administration-shows-zero-opening
	 *
	 * @return void
	 */
	public function testAFirstPeriodOpensAtZeroAndClosesOnItsMovement(): void {
		$service = $this->service(
			transactions: [
				['id' => 'tx-1', 'periodId' => '2026-Q1'],
				['id' => 'tx-2', 'periodId' => '2026-Q1'],
				['id' => 'tx-3', 'periodId' => '2026-Q1'],
			],
			lines: [
				['transactionId' => 'tx-1', 'periodId' => '2026-Q1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 1000.0],
				['transactionId' => 'tx-1', 'periodId' => '2026-Q1', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 1000.0],
				['transactionId' => 'tx-2', 'periodId' => '2026-Q1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 250.0],
				['transactionId' => 'tx-2', 'periodId' => '2026-Q1', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 250.0],
				['transactionId' => 'tx-3', 'periodId' => '2026-Q1', 'accountNumber' => '4000', 'side' => 'debit', 'amount' => 75.5],
				['transactionId' => 'tx-3', 'periodId' => '2026-Q1', 'accountNumber' => '1000', 'side' => 'credit', 'amount' => 75.5],
			]
		);

		$rows = $this->byAccount($service->compute('adm-1', '2026-Q1'));

		self::assertSame(['0500', '1000', '4000', '8000'], array_map('strval', array_keys($rows)));
		foreach ($rows as $account => $row) {
			self::assertSame(0.0, $row['openingBalance'], "opening of $account");
			self::assertSame(
				round($row['debitMovement'] - $row['creditMovement'], 2),
				$row['closingBalance'],
				"closing of $account equals its movement"
			);
		}

		self::assertSame(1250.0, $rows['1000']['debitMovement']);
		self::assertSame(75.5, $rows['1000']['creditMovement']);
		self::assertSame(1174.5, $rows['1000']['closingBalance']);
		self::assertSame(-1250.0, $rows['8000']['closingBalance']);

	}//end testAFirstPeriodOpensAtZeroAndClosesOnItsMovement()

	/**
	 * Q2 opens on Q1's closing of 10 000 debit and moves on Q2 postings only.
	 *
	 * @spec openspec/specs/bookkeeping-trial-balance/spec.md#scenario-subsequent-period-inherits-the-prior-closing-as-its-opening
	 *
	 * @return void
	 */
	public function testTheNextPeriodOpensOnThePriorClosingAndMovesOnItsOwnPostings(): void {
		$service = $this->service(
			transactions: [
				['id' => 'tx-q1', 'periodId' => '2026-Q1'],
				['id' => 'tx-q2', 'periodId' => '2026-Q2'],
			],
			lines: [
				['transactionId' => 'tx-q1', 'periodId' => '2026-Q1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 10000.0],
				['transactionId' => 'tx-q1', 'periodId' => '2026-Q1', 'accountNumber' => '0500', 'side' => 'credit', 'amount' => 10000.0],
				['transactionId' => 'tx-q2', 'periodId' => '2026-Q2', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 400.0],
				['transactionId' => 'tx-q2', 'periodId' => '2026-Q2', 'accountNumber' => '8000', 'side' => 'credit', 'amount' => 400.0],
			]
		);

		$rows = $this->byAccount($service->compute('adm-1', '2026-Q2', ['priorPeriodId' => '2026-Q1']));

		self::assertSame(10000.0, $rows['1000']['openingBalance']);
		self::assertSame(400.0, $rows['1000']['debitMovement'], 'only the Q2 posting moves');
		self::assertSame(0.0, $rows['1000']['creditMovement']);
		self::assertSame(10400.0, $rows['1000']['closingBalance']);

	}//end testTheNextPeriodOpensOnThePriorClosingAndMovesOnItsOwnPostings()

	/**
	 * The service over an in-memory store that honours the periodId filter.
	 *
	 * @param array<int, array<string, mixed>> $transactions The GLTransaction rows.
	 * @param array<int, array<string, mixed>> $lines        The GLLine rows.
	 *
	 * @return TrialBalanceService
	 */
	private function service(array $transactions, array $lines): TrialBalanceService {
		$rows = [
			'Account' => [
				['accountNumber' => '0500', 'name' => 'Eigen vermogen', 'accountType' => 'equity'],
				['accountNumber' => '1000', 'name' => 'Kas', 'accountType' => 'assets'],
				['accountNumber' => '4000', 'name' => 'Kosten', 'accountType' => 'expenses'],
				['accountNumber' => '8000', 'name' => 'Omzet', 'accountType' => 'revenue'],
			],
			'GLTransaction' => $transactions,
			'GLLine' => $lines,
		];

		$schema = '';
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnCallback(
			static function (string $name) use (&$schema, $objectService): ObjectServiceInterface {
				$schema = $name;
				return $objectService;
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config = []) use (&$schema, $rows): array {
				$period = ($config['filters']['periodId'] ?? null);
				return array_values(
					array_filter(
						($rows[$schema] ?? []),
						static fn (array $row): bool => $period === null || ($row['periodId'] ?? $period) === $period
					)
				);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		return new TrialBalanceService(appConfig: $appConfig, calculator: new TrialBalanceCalculator(), objectService: $objectService);

	}//end service()

	/**
	 * The result's rows keyed by account number.
	 *
	 * @param array<string, mixed> $result The compute() result.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function byAccount(array $result): array {
		return array_column($result['data'], null, 'accountNumber');

	}//end byAccount()
}//end class
