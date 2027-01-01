<?php

/**
 * Tail coverage for DepositReconciliationService::pollPending().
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\DepositReconciliationService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A pending deposit without a payment intent id is scanned but never sent
 * to the gateway status provider and never reconciled.
 */
#[CoversClass(\OCA\Shillinq\Service\DepositReconciliationService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class DepositReconciliationServiceCoverageTailTest extends TestCase {

	/**
	 * A deposit without an intent id is skipped.
	 *
	 * @return void
	 */
	public function testADepositWithoutIntentIdIsScannedButNotPolled(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('setRegister')->with('shillinq')->willReturnSelf();
		$objects->expects(self::once())->method('setSchema')->with('DepositPayment')->willReturnSelf();
		$objects->expects(self::once())->method('findAll')->willReturn([
			['state' => 'pending', 'paymentIntentId' => ''],
		]);
		$objects->expects(self::never())->method('saveObject');
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		$service = new DepositReconciliationService(
			appConfig: $config,
			logger: $this->createMock(LoggerInterface::class),
			objectService: $objects,
		);
		$asked = [];
		$counters = $service->pollPending(static function (string $intentId) use (&$asked): ?string {
			$asked[] = $intentId;
			return DepositReconciliationService::OUTCOME_AUTHORIZED;
		});

		self::assertSame(['scanned' => 1, 'reconciled' => 0], $counters);
		self::assertSame([], $asked);
	}//end testADepositWithoutIntentIdIsScannedButNotPolled()
}//end class
