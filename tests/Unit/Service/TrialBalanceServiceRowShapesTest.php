<?php

/**
 * Unit tests for TrialBalanceService row normalisation and elimination lines.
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
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Shillinq\Util\ObjectRows;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Entity, legacy and unusable rows; consolidation elimination lines are left out.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\TrialBalanceService::class)]
#[UsesClass(\OCA\Shillinq\Service\TrialBalanceCalculator::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
#[UsesClass(ObjectRows::class)]
final class TrialBalanceServiceRowShapesTest extends TestCase {

	/**
	 * Every row shape is normalised and elimination lines do not count.
	 *
	 * @return void
	 */
	public function testRowShapesAndEliminationLines(): void {
		$legacy = static fn (mixed $payload): object => new class($payload) {
			/**
			 * Constructor.
			 *
			 * @param mixed $payload The payload getObject() answers.
			 */
			public function __construct(private mixed $payload) {
			}//end __construct()

			/**
			 * Legacy payload.
			 *
			 * @return mixed
			 */
			public function getObject(): mixed {
				return $this->payload;
			}//end getObject()
		};
		$opaque = new class {
			/**
			 * A non-array payload.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'x';
			}//end jsonSerialize()
		};

		$rows = [
			'Account' => [
				new ObjectEntityStub(payload: ['accountNumber' => '1000', 'name' => 'Bank', 'accountType' => 'assets']),
				$legacy(['accountNumber' => '2000', 'name' => 'Schulden', 'accountType' => 'liabilities']),
				$legacy('broken'),
				$opaque,
				42,
			],
			'GLTransaction' => [['id' => 'tx-1']],
			'GLLine' => [
				['transactionId' => 'tx-1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 100.0],
				['transactionId' => 'tx-1', 'accountNumber' => '2000', 'side' => 'credit', 'amount' => 100.0],
				['transactionId' => 'tx-1', 'accountNumber' => '1000', 'side' => 'debit', 'amount' => 999.0, 'eliminationFlag' => true],
			],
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
			static function () use (&$schema, $rows): array {
				return $rows[$schema] ?? [];
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');
		$service = new TrialBalanceService(appConfig: $appConfig, calculator: new TrialBalanceCalculator(), objectService: $objectService);

		$result = $service->compute('adm-1', '2026-Q1');

		self::assertSame(['1000', '2000'], array_column($result['data'], 'accountNumber'));
		self::assertSame(['Bank', 'Schulden'], array_column($result['data'], 'accountName'));
		self::assertSame(100.0, $result['data'][0]['debitMovement']);
		self::assertTrue($result['isBalanced']);

	}//end testRowShapesAndEliminationLines()
}//end class
