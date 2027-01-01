<?php

/**
 * Unit tests for FxRevaluationRun.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Treasury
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

namespace OCA\Shillinq\Tests\Unit\Service\Treasury;

use DateTimeImmutable;
use OCA\Shillinq\Service\Treasury\FxRevaluationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One period-end foreign-exchange revaluation, carried as given and unchangeable.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(FxRevaluationRun::class)]
final class FxRevaluationRunTest extends TestCase {

	/**
	 * A run for one period of one administration.
	 *
	 * @return FxRevaluationRun
	 */
	private function aRun(): FxRevaluationRun {
		return new FxRevaluationRun(
			administrationId: 'adm-1',
			periodId: 'p-2026-12',
			functionalCurrency: 'EUR',
			periodEndDate: new DateTimeImmutable('2026-12-31'),
			asOf: new DateTimeImmutable('2027-01-02'),
		);
	}//end aRun()

	/**
	 * The administration, period, currency and both dates are carried as given.
	 *
	 * @return void
	 */
	public function testTheValuesAreCarriedAsGiven(): void {
		$run = $this->aRun();

		self::assertSame('adm-1', $run->administrationId);
		self::assertSame('p-2026-12', $run->periodId);
		self::assertSame('EUR', $run->functionalCurrency);
		self::assertSame('2026-12-31', $run->periodEndDate->format('Y-m-d'));
		self::assertSame('2027-01-02', $run->asOf->format('Y-m-d'));
	}//end testTheValuesAreCarriedAsGiven()

	/**
	 * The period end and the rate date are separate: revaluing after the period ended is possible.
	 *
	 * @return void
	 */
	public function testThePeriodEndAndTheRateDateAreSeparate(): void {
		$run = $this->aRun();

		self::assertTrue($run->asOf > $run->periodEndDate);
	}//end testThePeriodEndAndTheRateDateAreSeparate()

	/**
	 * A run cannot be changed after construction.
	 *
	 * @return void
	 */
	public function testARunIsReadonly(): void {
		$run = $this->aRun();

		$this->expectException(\Error::class);
		$run->periodId = 'p-2027-01';
	}//end testARunIsReadonly()
}//end class
