<?php

/**
 * Scenario test: a planned holiday lowers the forecast and the chance of reaching the norm.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-prognose-includeert-geplande-vakantie
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\UrenPrognoseService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers the scenario "Prognose includeert geplande vakantie" (REQ-URC-002) with its own data:
 * a holiday from 15 July to 9 August.
 */
final class UrenPrognosePlannedHolidayTest extends TestCase {

	/**
	 * The forecast for a steady 5 hours a day over the last 12 weeks before 30 June 2026.
	 *
	 * @param array<int, string> $vakanties The holiday ranges.
	 *
	 * @return array<string, mixed>
	 */
	private function forecast(array $vakanties): array {
		$tallies = [];
		$endTs   = strtotime(datetime: '2026-06-30');
		for ($i = 0; $i < 84; $i++) {
			$tallies[gmdate(format: 'Y-m-d', timestamp: ($endTs - ($i * 86400)))] = 5.0;
		}

		$service = new UrenPrognoseService(logger: $this->createMock(originalClassName: LoggerInterface::class));

		return $service->bouwPrognose(
			input: [
				'asOf'         => '2026-07-01',
				'calendarYear' => 2026,
				'currentHours' => 420.0,
				'dailyTallies' => $tallies,
				'vakanties'    => $vakanties,
				'purposeNorm'  => 1225,
			]
		);
	}//end forecast()

	/**
	 * A holiday from 15 July to 9 August cuts July and August, leaves the other months
	 * alone, and lowers kansAchievedNorm because the year no longer reaches 1225 hours.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-prognose-includeert-geplande-vakantie
	 *
	 * @return void
	 */
	public function testPlannedHolidayLowersForecastAndChanceOfNorm(): void {
		$without = $this->forecast(vakanties: []);
		$with    = $this->forecast(vakanties: ['2026-07-15/2026-08-09']);

		// Without the holiday the steady pace reaches the norm.
		self::assertGreaterThanOrEqual(expected: 1225.0, actual: $without['totalForecast']);

		// The holiday months are cut; the months after it are not.
		self::assertEqualsWithDelta(expected: ($without['perMonthPrognose']['2026-07'] / 2), actual: $with['perMonthPrognose']['2026-07'], delta: 0.01);
		self::assertEqualsWithDelta(expected: ($without['perMonthPrognose']['2026-08'] / 2), actual: $with['perMonthPrognose']['2026-08'], delta: 0.01);
		self::assertSame(expected: $without['perMonthPrognose']['2026-09'], actual: $with['perMonthPrognose']['2026-09']);
		self::assertSame(expected: ['2026-07-15/2026-08-09'], actual: $with['vakanties']);

		// The year total drops under the norm, and the chance of reaching it drops with it.
		self::assertLessThan(expected: 1225.0, actual: $with['totalForecast']);
		self::assertLessThan(expected: $without['kansAchievedNorm'], actual: $with['kansAchievedNorm']);
		// Still above 80% of the norm, so the chance halves rather than collapsing.
		self::assertSame(expected: $without['prognoseConfidence'], actual: $without['kansAchievedNorm']);
		self::assertSame(expected: round(num: ($with['prognoseConfidence'] * 0.5), precision: 2), actual: $with['kansAchievedNorm']);
	}//end testPlannedHolidayLowersForecastAndChanceOfNorm()
}//end class
