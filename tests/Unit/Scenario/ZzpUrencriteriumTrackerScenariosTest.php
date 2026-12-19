<?php

/**
 * Scenario tests for the zzp-urencriterium-tracker spec.
 *
 * Each test drives the shipped services with the GIVEN of one spec scenario
 * and asserts its THEN lines. The scenarios have no screen of their own, so
 * this suite is their proof instead of a Playwright test.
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
 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Guard\UrenDagregistratieGuard;
use OCA\Shillinq\Guard\UrencriteriumYearGuard;
use OCA\Shillinq\Service\GrotendeelsCriteriumService;
use OCA\Shillinq\Service\UrenNormDeterminationService;
use OCA\Shillinq\Service\UrenPrognoseService;
use OCA\Shillinq\Service\UrenTallyService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One test per zzp-urencriterium-tracker scenario that the services decide.
 */
final class ZzpUrencriteriumTrackerScenariosTest extends TestCase {

	/**
	 * Build the norm determination service with the real year guard.
	 *
	 * @return UrenNormDeterminationService
	 */
	private function normService(): UrenNormDeterminationService {
		$logger = $this->createMock(LoggerInterface::class);
		return new UrenNormDeterminationService(
			guard: new UrencriteriumYearGuard(logger: $logger),
			logger: $logger
		);
	}//end normService()

	/**
	 * Twelve weeks of a constant number of hours per day, ending at $end.
	 *
	 * @param string $end         Last day, Y-m-d.
	 * @param float  $hoursPerDay Hours on every day.
	 *
	 * @return array<string, float>
	 */
	private function steadyTallies(string $end, float $hoursPerDay): array {
		$tallies = [];
		$endTs = strtotime($end);
		for ($i = 0; $i < 84; $i++) {
			$tallies[gmdate('Y-m-d', ($endTs - ($i * 86400)))] = $hoursPerDay;
		}

		return $tallies;
	}//end steadyTallies()

	/**
	 * Initialisatie met AO: UWV-AO 80-100% sets the 800 norm on lid 5.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#initialisatie-met-ao
	 *
	 * @return void
	 */
	public function testInitialisatieMetAoSets800OnLid5(): void {
		$seed = $this->normService()->bouwSeedRecord(
			profiel: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-ao',
				'calendarYear' => 2026,
				'arbeidsongeschikt' => true,
			]
		);

		self::assertSame(800, $seed['purposeNorm']);
		self::assertSame('art. 3.6 lid 5 Wet IB 2001', $seed['normBasis']);

	}//end testInitialisatieMetAoSets800OnLid5()

	/**
	 * 800-uren-norm bij WIA: a 2026 year for an AO-configured ondernemer.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#800-uren-norm-bij-wia
	 *
	 * @return void
	 */
	public function testWiaYearIsCreatedWith800Norm(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$guard = new UrencriteriumYearGuard(logger: $logger);
		$service = new UrenNormDeterminationService(guard: $guard, logger: $logger);

		$year = $service->bouwSeedRecord(
			profiel: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-wia',
				'calendarYear' => 2026,
				'arbeidsongeschikt' => true,
			]
		);

		self::assertSame(2026, $year['calendarYear']);
		self::assertSame(800, $year['purposeNorm']);
		self::assertSame('art. 3.6 lid 5 Wet IB 2001', $year['normBasis']);
		self::assertTrue($guard->validateOnSave(year: $year));

	}//end testWiaYearIsCreatedWith800Norm()

	/**
	 * Reistijd-cap toegepast: 6 hours of travel count as 4, with the cap note.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#reistijd-cap-toegepast
	 *
	 * @return void
	 */
	public function testReistijdCapCountsFourAndLogsNote(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$service = new UrenTallyService(
			guard: new UrenDagregistratieGuard(logger: $logger),
			logger: $logger
		);

		$result = $service->tallyDag(
			entries: [['category' => 'TRAVEL_TIME_BUSINESS', 'hours' => 6]]
		);

		self::assertSame(4.0, $result['totalHours']);
		self::assertSame(4.0, $result['perCategory']['TRAVEL_TIME_BUSINESS']);
		self::assertCount(1, $result['overages']);
		self::assertSame(
			'Reistijd-cap toegepast: 2 uur niet meegeteld',
			$result['overages'][0]['notitie']
		);

	}//end testReistijdCapCountsFourAndLogsNote()

	/**
	 * Prognose past seizoenscorrectie toe: August sits 25% under the average.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#prognose-past-seizoenscorrectie-toe
	 *
	 * @return void
	 */
	public function testAugustPrognoseIs25PercentUnderAverage(): void {
		$result = (new UrenPrognoseService(logger: $this->createMock(LoggerInterface::class)))->bouwPrognose(
			input: [
				'asOf' => '2026-06-30',
				'calendarYear' => 2026,
				'currentHours' => 0.0,
				'dailyTallies' => $this->steadyTallies('2026-06-30', 5.0),
				'purposeNorm' => 1225,
			]
		);

		// October carries a neutral seasonal factor and every month is modelled
		// as 4.33 weeks, so October is the rolling average for a month.
		$augustus = $result['perMonthPrognose']['2026-08'];
		$oktober = $result['perMonthPrognose']['2026-10'];

		self::assertEqualsWithDelta(0.75 * $oktober, $augustus, 0.01);
		self::assertSame('v3.2-12wk-seasonal', $result['modelVersion']);

	}//end testAugustPrognoseIs25PercentUnderAverage()

	/**
	 * Loondienst > onderneming: 1670 loondienst against 1240 onderneming hours.
	 *
	 * The NIET_GROTENDEELS_ONDERNEMING marking is stored as its English enum
	 * value NON_LARGELY_ENTERPRISE (RenameDutchColumnsMap).
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#loondienst-onderneming
	 *
	 * @return void
	 */
	public function testLoondienstMajorityBlocksAftrekDespite1225Hours(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$service = new GrotendeelsCriteriumService(
			guard: new UrencriteriumYearGuard(logger: $logger),
			logger: $logger
		);

		$patch = $service->bouwPatch(
			dagregistraties: [['hours' => 1240]],
			employmentHours: 1670.0
		);

		self::assertSame('NON_LARGELY_ENTERPRISE', $patch['largelyCriterium']);
		self::assertTrue($patch['blokkeertZelfstandigenaftrek']);

	}//end testLoondienstMajorityBlocksAftrekDespite1225Hours()
}//end class
