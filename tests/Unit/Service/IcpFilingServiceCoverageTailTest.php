<?php

/**
 * Evidence lookup of an ICP correction for lines without a buyer.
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\IcpCalculator;
use OCA\Shillinq\Service\IcpFilingService;
use OCA\Shillinq\Service\IcpService;
use OCA\Shillinq\Service\ViesService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A corrective line without a buyer VAT-ID gets no VIES evidence lookup.
 */
#[CoversClass(\OCA\Shillinq\Service\IcpFilingService::class)]
#[UsesClass(\OCA\Shillinq\Support\RegisterSlug::class)]
final class IcpFilingServiceCoverageTailTest extends TestCase {

	/**
	 * Only the line with a buyer is looked up; the buyerless one is skipped.
	 *
	 * @return void
	 */
	public function testBuyerlessLineIsSkippedForEvidence(): void {
		$lines = [
			['buyerVatId' => '', 'supplyType' => 'L', 'amountExclVat' => 50.0],
			['buyerVatId' => 'DE123456789', 'supplyType' => 'L', 'amountExclVat' => 100.0],
		];
		$calculator = $this->createMock(IcpCalculator::class);
		$calculator->method('aggregateLines')->willReturn($lines);
		$calculator->method('totals')->willReturn(['total' => 150.0, 'totalGoods' => 150.0, 'totalServices' => 0.0, 'totalTriangulation' => 0.0]);

		$vies = $this->createMock(ViesService::class);
		$vies->expects(self::once())->method('findRecentValid')
			->with(administrationId: 'adm-1', vatId: 'DE123456789')
			->willReturn(['requestId' => 'req-9', 'valid' => true]);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects(self::once())->method('saveObject');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('shillinq');

		$service = new IcpFilingService(
			appConfig: $appConfig,
			calculator: $calculator,
			icp: $this->createMock(IcpService::class),
			vies: $vies,
			objectService: $objectService,
		);

		$result = $service->createCorrection(administrationId: 'adm-1', correctsPeriod: '2026-Q1', correctiveLines: $lines, reason: 'Fix');

		self::assertSame([['buyerVatId' => 'DE123456789', 'requestId' => 'req-9', 'valid' => true]], $result['evidence']);
		self::assertTrue($result['saved']);
		self::assertSame($lines, $result['lines']);
	}//end testBuyerlessLineIsSkippedForEvidence()
}//end class
