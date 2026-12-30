<?php

/**
 * Threshold classification of the UrencriteriumYearGuard.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Guard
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

namespace OCA\Shillinq\Tests\Unit\Guard;

use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * bepaalDrempelStatus() over every band and its boundaries.
 */
#[CoversClass(\OCA\Shillinq\Guard\UrencriteriumYearGuard::class)]
final class UrencriteriumYearGuardCoverageTailTest extends TestCase {

	/**
	 * Hours, forecast, norm and the expected status.
	 *
	 * @return array<string, array{0: float, 1: float, 2: int, 3: string}>
	 */
	public static function bands(): array {
		return [
			'realised hours reach the norm'     => [1225.0, 0.0, 1225, 'ACHIEVED'],
			'forecast reaches the norm'         => [600.0, 1225.0, 1225, 'ON_RATE'],
			'forecast exactly 80% of the norm'  => [600.0, 980.0, 1225, 'RISK'],
			'forecast just under 80%'           => [600.0, 979.9, 1225, 'CRITICAL'],
			'nothing realised, nothing forecast' => [0.0, 0.0, 1225, 'CRITICAL'],
		];
	}//end bands()

	/**
	 * Each band maps to its status; realised hours win over the forecast.
	 *
	 * @param float  $hours    Realised hours.
	 * @param float  $forecast Forecast year-end hours.
	 * @param int    $norm     The norm.
	 * @param string $expected Expected status.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('bands')]
	public function testDrempelStatus(float $hours, float $forecast, int $norm, string $expected): void {
		$guard = new UrencriteriumYearGuard(logger: new NullLogger());

		self::assertSame($expected, $guard->bepaalDrempelStatus($hours, $forecast, $norm));
	}//end testDrempelStatus()
}//end class
