<?php

/**
 * Scenario tests for the bookkeeping-bcf-vat-compensation spec.
 *
 * Each test drives the shipped BcfCompensationCalculator with the GIVEN of one
 * spec scenario and asserts its THEN. The scenario has no screen of its own, so
 * this suite is its proof instead of a Playwright test.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-bcf-vat-compensation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Service\BcfCompensationCalculator;
use PHPUnit\Framework\TestCase;

/**
 * One test per bookkeeping-bcf-vat-compensation scenario that the calculator decides.
 */
final class BookkeepingBcfVatCompensationScenariosTest extends TestCase {

	/**
	 * Scenario: A controller computes the third quarter claim.
	 *
	 * EUR 21,000 of VAT on an account compensable at 100 percent and EUR 4,200 on
	 * an account at 50 percent give EUR 23,100, with both accounts in the breakdown.
	 *
	 * @return void
	 */
	public function testAControllerComputesTheThirdQuarterClaim(): void {
		$result = (new BcfCompensationCalculator())->computeCompensation(
			['3610' => 21000.0, '4100' => 4200.0],
			[
				'3610' => ['bcfCompensable' => true, 'compensablePercentage' => 100],
				'4100' => ['bcfCompensable' => true, 'compensablePercentage' => 50],
			]
		);

		self::assertSame(23100.0, $result['totalCompensableAmount']);
		self::assertSame(['3610', '4100'], array_column($result['breakdown'], 'accountNumber'));
		self::assertSame([21000.0, 2100.0], array_column($result['breakdown'], 'compensableAmount'));
		self::assertSame([100, 50], array_column($result['breakdown'], 'compensablePercentage'));
	}//end testAControllerComputesTheThirdQuarterClaim()
}//end class
