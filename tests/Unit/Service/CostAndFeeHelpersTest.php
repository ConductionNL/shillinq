<?php

/**
 * Unit tests for small helpers of the cost, settlement and fee services.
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
 * @spec openspec/specs/bookkeeping-market-government-separation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\ComposedCostCents;
use OCA\Shillinq\Service\FeeScheduleService;
use OCA\Shillinq\Service\GRIRSettlementRun;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ComposedCostCents::baseBeforeMarkup, GRIRSettlementRun's amount
 * predicates, and FeeScheduleService::isValidOn and ::tupleKey.
 */
class CostAndFeeHelpersTest extends TestCase {

	/**
	 * The base is every cost part plus every overhead bucket, without the markup.
	 *
	 * @return void
	 */
	public function testTheBaseSumsEveryCostPartButNotTheMarkup(): void {
		$cost = new ComposedCostCents();
		$this->assertSame(0, $cost->baseBeforeMarkup());

		$cost->payrollCost     = 1000;
		$cost->materials       = 200;
		$cost->depreciations   = 30;
		$cost->capitalCost     = 4;
		$cost->overheadBuckets = ['housing' => 500, 'it' => 60];
		$cost->profitMarkup    = 7000;

		$this->assertSame(1794, $cost->baseBeforeMarkup());
		$this->assertSame(8794, $cost->total());
	}//end testTheBaseSumsEveryCostPartButNotTheMarkup()

	/**
	 * A settlement has monetary value when either total is positive.
	 *
	 * @return void
	 */
	public function testASettlementHasMonetaryValueWhenATotalIsPositive(): void {
		$run = new GRIRSettlementRun(administrationId: 'adm', threeWayMatch: []);
		$this->assertFalse($run->hasMonetaryValue());

		$run->totalInclVat = 121;
		$this->assertTrue($run->hasMonetaryValue(), 'only the incl-VAT total');

		$run->totalInclVat = 0;
		$run->totalExclVat = 100;
		$this->assertTrue($run->hasMonetaryValue(), 'only the excl-VAT total');

		$run->totalExclVat = -100;
		$this->assertFalse($run->hasMonetaryValue(), 'a negative total is not value');
	}//end testASettlementHasMonetaryValueWhenATotalIsPositive()

	/**
	 * A settlement has leg amounts when the excl-VAT or VAT total is not zero, negatives included.
	 *
	 * @return void
	 */
	public function testASettlementHasLegAmountsWhenTheExclOrVatTotalIsNotZero(): void {
		$run = new GRIRSettlementRun(administrationId: 'adm', threeWayMatch: []);
		$this->assertFalse($run->hasLegAmounts());

		$run->totalVat = 21;
		$this->assertTrue($run->hasLegAmounts(), 'only VAT');

		$run->totalVat = 0;
		$run->totalExclVat = -100;
		$this->assertTrue($run->hasLegAmounts(), 'a credit leg counts');

		$run->totalExclVat = 0;
		$run->totalInclVat = 121;
		$this->assertFalse($run->hasLegAmounts(), 'the incl-VAT total alone is not a leg');
	}//end testASettlementHasLegAmountsWhenTheExclOrVatTotalIsNotZero()

	/**
	 * A schedule is valid from its first day, through its last, or open-ended.
	 *
	 * @return void
	 */
	public function testAScheduleIsValidWithinItsDates(): void {
		$service = $this->feeScheduleService();

		$this->assertFalse($service->isValidOn(['validTo' => '2026-12-31'], '2026-06-01'), 'no start date never applies');
		$this->assertFalse($service->isValidOn(['validFrom' => '2026-06-01'], '2026-05-31'), 'the day before it starts');
		$this->assertTrue($service->isValidOn(['validFrom' => '2026-06-01'], '2026-06-01'), 'the first day');
		$this->assertTrue($service->isValidOn(['validFrom' => '2026-06-01'], '2030-01-01'), 'open-ended');
		$this->assertTrue($service->isValidOn(['validFrom' => '2026-06-01', 'validTo' => '2026-06-30'], '2026-06-30'), 'the last day');
		$this->assertFalse($service->isValidOn(['validFrom' => '2026-06-01', 'validTo' => '2026-06-30'], '2026-07-01'), 'the day after it ends');
	}//end testAScheduleIsValidWithinItsDates()

	/**
	 * The tuple key joins the six parts in a fixed order, with missing parts empty.
	 *
	 * @return void
	 */
	public function testTheTupleKeyJoinsTheSixPartsInOrder(): void {
		$service = $this->feeScheduleService();

		$this->assertSame(
			'app|reg|sch|prop|val|var',
			$service->tupleKey(['variantValue' => 'var', 'typeValue' => 'val', 'typeProperty' => 'prop', 'schema' => 'sch', 'register' => 'reg', 'targetApp' => 'app', 'ignored' => 'x'])
		);
		$this->assertSame('app|reg||||', $service->tupleKey(['targetApp' => 'app', 'register' => 'reg']));
		$this->assertSame('|||||', $service->tupleKey([]));
	}//end testTheTupleKeyJoinsTheSixPartsInOrder()

	/**
	 * A fee schedule service over mocks that are never called.
	 *
	 * @return FeeScheduleService
	 */
	private function feeScheduleService(): FeeScheduleService {
		return new FeeScheduleService(
			$this->createMock(ObjectServiceInterface::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end feeScheduleService()
}//end class
