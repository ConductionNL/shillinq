<?php

/**
 * Unit tests for checking a broken fiscal year's VAT returns (REQ-TVRB-002).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Vat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-4.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Vat;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Contract\ObjectSaveOptions as PublishedObjectSaveOptions;
use OCA\Shillinq\Service\Vat\VatFiscalYearCorrectionService;
use OCA\Shillinq\Service\VatSuppletieDetectionService;
use OCA\Shillinq\Service\VatSuppletieRefusedException;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCA\Shillinq\Tests\Unit\Service\Support\ObjectEntityStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The lookups and the edges of the fiscal-year check.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class VatFiscalYearCorrectionServiceTest extends TestCase {

	/**
	 * The service over a store, with a register setting that is empty.
	 *
	 * @param InMemoryObjectServiceStub        $store     The store.
	 * @param VatSuppletieDetectionService|null $suppletie The detection, a stub when null.
	 *
	 * @return VatFiscalYearCorrectionService
	 */
	private function service(InMemoryObjectServiceStub $store, ?VatSuppletieDetectionService $suppletie = null): VatFiscalYearCorrectionService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		return new VatFiscalYearCorrectionService(
			objectService: $store,
			appConfig: $appConfig,
			suppletie: $suppletie ?? $this->createStub(VatSuppletieDetectionService::class)
		);
	}//end service()

	/**
	 * A fiscal year is found by id; an empty or unknown id finds nothing.
	 *
	 * @return void
	 */
	public function testFindFiscalYear(): void {
		$store = new InMemoryObjectServiceStub(['FiscalYear' => [['id' => 'fy-1', 'startDate' => '2025-07-01']]]);
		$service = $this->service($store);

		self::assertSame('2025-07-01', $service->findFiscalYear('fy-1')['startDate'] ?? null);
		self::assertNull($service->findFiscalYear(''));
		self::assertNull($service->findFiscalYear('fy-missing'));
	}//end testFindFiscalYear()

	/**
	 * A fiscal year without dates is refused.
	 *
	 * @return void
	 */
	public function testAYearWithoutDatesIsRefused(): void {
		$this->expectException(VatSuppletieRefusedException::class);
		$this->expectExceptionMessage('The fiscal year has no start or end date.');

		$this->service(new InMemoryObjectServiceStub())->check(['id' => 'fy-1', 'startDate' => '2025-07-01']);
	}//end testAYearWithoutDatesIsRefused()

	/**
	 * A correction saved back without an id keeps the id it had.
	 *
	 * @return void
	 */
	public function testACorrectionSavedWithoutIdKeepsItsOwnId(): void {
		$store = new class (
			[
				'Administration' => [['id' => 'adm-1', 'nonCalendarFiscalYear' => true]],
				'BtwAangifte' => [
					['id' => 'r-1', 'administrationId' => 'adm-1', 'returnNumber' => 'Q3', 'startDate' => '2025-07-01', 'endDate' => '2025-09-30', 'statusCode' => 'filed'],
				],
			]
		) extends InMemoryObjectServiceStub {
			/**
			 * Saves nothing and answers an entity without an id.
			 *
			 * @param array                                        $object        The object.
			 * @param ObjectSaveOptions|PublishedObjectSaveOptions $options       Options.
			 * @param bool                                         $_rbac         Ignored.
			 * @param bool                                         $_multitenancy Ignored.
			 *
			 * @return ObjectEntityInterface
			 */
			public function saveObject(
				array $object,
				ObjectSaveOptions|PublishedObjectSaveOptions $options = new ObjectSaveOptions(),
				bool $_rbac = true,
				bool $_multitenancy = true
			): ObjectEntityInterface {
				return new ObjectEntityStub(payload: []);
			}//end saveObject()
		};

		$suppletie = $this->createMock(VatSuppletieDetectionService::class);
		$suppletie->expects(self::once())->method('detect')->with('r-1')->willReturn(['id' => 'corr-1']);
		$suppletie->method('correctionTotal')->willReturn(12.345);

		$result = $this->service($store, $suppletie)->check(
			['id' => 'fy-1', 'administrationId' => 'adm-1', 'startDate' => '2025-07-01', 'endDate' => '2026-06-30']
		);

		self::assertSame('2025/2026', $result['fiscalYear']);
		self::assertSame(12.35, $result['total']);
		self::assertSame('corr-1', $result['returns'][0]['correctionId']);
		self::assertTrue($result['returns'][0]['drift']);
	}//end testACorrectionSavedWithoutIdKeepsItsOwnId()
}//end class
