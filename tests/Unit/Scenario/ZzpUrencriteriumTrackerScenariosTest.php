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
	 * Tally na dagregistratie: 8.5 hours raise the year-to-date hours by 8.5
	 * and the recalculated forecast carries them.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#tally-na-dagregistratie
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-tally-na-dagregistratie
	 *
	 * @return void
	 */
	public function testDagregistratieRaisesCurrentHoursAndForecast(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$tally = new UrenTallyService(guard: new UrenDagregistratieGuard(logger: $logger), logger: $logger);
		$before = $tally->tallyYearToDate(entries: [['category' => 'BILLABLE_CLIENT_WORK', 'hours' => 100]], now: '2026-05-20T23:00:00+00:00');
		$after = $tally->tallyYearToDate(
			entries: [['category' => 'BILLABLE_CLIENT_WORK', 'hours' => 100], ['category' => 'BILLABLE_CLIENT_WORK', 'hours' => 8.5]],
			now: '2026-05-21T23:00:00+00:00'
		);

		self::assertSame(8.5, ($after['currentHours'] - $before['currentHours']));

		$forecast = new UrenPrognoseService(logger: $logger);
		$input = ['asOf' => '2026-05-21', 'calendarYear' => 2026, 'dailyTallies' => $this->steadyTallies('2026-05-21', 5.0), 'purposeNorm' => 1225];
		$old = $forecast->bouwPrognose(input: ($input + ['currentHours' => $before['currentHours']]));
		$new = $forecast->bouwPrognose(input: ($input + ['currentHours' => $after['currentHours']]));

		self::assertEqualsWithDelta(8.5, ($new['totalForecast'] - $old['totalForecast']), 0.001);

	}//end testDagregistratieRaisesCurrentHoursAndForecast()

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
	 * Prognose includeert geplande vakantie: the holiday months drop and the chance of reaching the norm falls.
	 *
	 * The forecast works per month: a month the holiday covers in full is forecast at 0 hours, a month it
	 * covers in part at half. A holiday of 15 July to 9 August therefore halves July and August.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#prognose-includeert-geplande-vakantie
	 *
	 * @return void
	 */
	public function testPlannedHolidayLowersForecastAndChanceOfNorm(): void {
		$service = new UrenPrognoseService(logger: $this->createMock(LoggerInterface::class));
		$input = [
			'asOf' => '2026-06-30',
			'calendarYear' => 2026,
			'currentHours' => 340.0,
			'dailyTallies' => $this->steadyTallies('2026-06-30', 5.0),
			'purposeNorm' => 1225,
		];

		$without = $service->bouwPrognose(input: $input);
		$with = $service->bouwPrognose(input: ($input + ['vakanties' => ['2026-07-15/2026-08-09']]));

		self::assertEqualsWithDelta(0.5 * $without['perMonthPrognose']['2026-07'], $with['perMonthPrognose']['2026-07'], 0.01);
		self::assertEqualsWithDelta(0.5 * $without['perMonthPrognose']['2026-08'], $with['perMonthPrognose']['2026-08'], 0.01);
		self::assertSame($without['perMonthPrognose']['2026-09'], $with['perMonthPrognose']['2026-09']);
		self::assertLessThan($without['totalForecast'], $with['totalForecast']);
		self::assertGreaterThanOrEqual(1225.0, $without['totalForecast']);
		self::assertLessThan(1225.0, $with['totalForecast']);
		self::assertLessThan($without['kansAchievedNorm'], $with['kansAchievedNorm']);

		$whole = $service->bouwPrognose(input: ($input + ['vakanties' => ['2026-08-01/2026-08-31']]));
		self::assertSame(0.0, $whole['perMonthPrognose']['2026-08']);

	}//end testPlannedHolidayLowersForecastAndChanceOfNorm()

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

	/**
	 * The UrenCategorie seed objects the register ships, keyed by code.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function seededCategories(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/register.d/20-zzp-urencriterium-tracker.json';
		$register = json_decode((string)file_get_contents($file), true);
		$categories = [];
		foreach ($register['objects'] as $object) {
			if (($object['@self']['schema'] ?? '') === 'UrenCategorie') {
				$categories[$object['code']] = $object;
			}
		}

		return $categories;
	}//end seededCategories()

	/**
	 * The keys of an array, sorted.
	 *
	 * @param array<string, mixed> $map The map.
	 *
	 * @return array<int, string>
	 */
	private static function sortedKeys(array $map): array {
		$keys = array_keys($map);
		sort($keys);
		return $keys;
	}//end sortedKeys()

	/**
	 * The day-registration guard with a silent logger.
	 *
	 * @return UrenDagregistratieGuard
	 */
	private function dagGuard(): UrenDagregistratieGuard {
		return new UrenDagregistratieGuard(logger: $this->createMock(LoggerInterface::class));
	}//end dagGuard()

	/**
	 * Initialisatie reguliere IB-ondernemer: the 1.225 norm, grotendeels not
	 * applicable, and the standard category set ships with the register.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#initialisatie-reguliere-ib-ondernemer
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-initialisatie-reguliere-ib-ondernemer
	 *
	 * @return void
	 */
	public function testInitialisatieReguliereOndernemerSets1225AndStandardCategories(): void {
		$seed = $this->normService()->bouwSeedRecord(
			profiel: [
				'administrationId' => 'adm-1',
				'enterpriseId' => 'ond-eenmanszaak',
				'calendarYear' => 2026,
			]
		);

		self::assertSame(1225, $seed['purposeNorm']);
		self::assertSame('NON_APPLICABLE', $seed['largelyCriterium']);
		self::assertSame(
			['ACQUISITION', 'ADMINISTRATION', 'BILLABLE_CLIENT_WORK', 'FICTION_ZEZ', 'R_AND_D_WBSO', 'TRAINING', 'TRAVEL_TIME_BUSINESS'],
			self::sortedKeys(self::seededCategories())
		);

	}//end testInitialisatieReguliereOndernemerSets1225AndStandardCategories()

	/**
	 * Acquisitietijd zonder cap: 3 hours of acquisition all count, and the
	 * category carries the HR 1996 grondslag.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#acquisitietijd-zonder-cap
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-acquisitietijd-zonder-cap
	 *
	 * @return void
	 */
	public function testAcquisitietijdCountsFullyWithGrondslag(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$service = new UrenTallyService(guard: new UrenDagregistratieGuard(logger: $logger), logger: $logger);

		$result = $service->tallyDag(entries: [['category' => 'ACQUISITION', 'hours' => 3]]);

		self::assertSame(3.0, $result['totalHours']);
		self::assertSame([], $result['overages']);
		self::assertSame('HR 22 mei 1996, BNB 1996/302', self::seededCategories()['ACQUISITION']['fiscalSource']);

	}//end testAcquisitietijdCountsFullyWithGrondslag()

	/**
	 * Scholing met bewijsvereiste: 8 hours of training are refused until
	 * evidence is attached, and the category is marked evidence-required.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scholing-met-bewijsvereiste
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-scholing-met-bewijsvereiste
	 *
	 * @return void
	 */
	public function testScholingIsOnlyFinalWithEvidence(): void {
		$entry = [
			'enterpriseId' => 'ond-1',
			'date' => '2026-05-21',
			'category' => 'TRAINING',
			'hours' => 8,
			'registrationMoment' => '2026-05-21T18:00:00Z',
		];

		self::assertTrue(self::seededCategories()['TRAINING']['evidenceRequired']);
		self::assertFalse($this->dagGuard()->validateOnSave(entry: $entry));
		self::assertTrue($this->dagGuard()->validateOnSave(entry: $entry + ['backfillEvidence' => 'file-diploma-1']));

	}//end testScholingIsOnlyFinalWithEvidence()

	/**
	 * Backfill 5 dagen geleden: accepted without reason or evidence, labelled
	 * "Backfill T+5 dagen".
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#backfill-5-dagen-geleden
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-backfill-5-dagen-geleden
	 *
	 * @return void
	 */
	public function testBackfillFiveDaysIsAcceptedAndLabelled(): void {
		$entry = [
			'enterpriseId' => 'ond-1',
			'date' => '2026-05-16',
			'category' => 'ADMINISTRATION',
			'hours' => 1,
			'registrationMoment' => '2026-05-21T10:00:00Z',
		];

		self::assertTrue($this->dagGuard()->validateOnSave(entry: $entry));
		self::assertSame(
			'Backfill T+5 dagen',
			$this->dagGuard()->bepaalBackfillLabel(date: $entry['date'], registrationMoment: $entry['registrationMoment'])
		);

	}//end testBackfillFiveDaysIsAcceptedAndLabelled()

	/**
	 * Backfill 6 weken geleden: a reason and evidence are both required, and
	 * the entry carries its own backfill label.
	 *
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#backfill-6-weken-geleden
	 * @spec openspec/specs/zzp-urencriterium-tracker/spec.md#scenario-backfill-6-weken-geleden
	 *
	 * @return void
	 */
	public function testBackfillSixWeeksNeedsReasonAndEvidence(): void {
		$entry = [
			'enterpriseId' => 'ond-1',
			'date' => '2026-04-05',
			'category' => 'BILLABLE_CLIENT_WORK',
			'hours' => 6,
			'registrationMoment' => '2026-05-21T10:00:00Z',
		];
		$guard = $this->dagGuard();

		self::assertFalse($guard->validateOnSave(entry: $entry));
		self::assertFalse($guard->validateOnSave(entry: $entry + ['backfillReason' => 'Factuur van 20 mei']));
		self::assertFalse($guard->validateOnSave(entry: $entry + ['backfillEvidence' => 'mail-12']));
		self::assertTrue(
			$guard->validateOnSave(entry: $entry + ['backfillReason' => 'Factuur van 20 mei', 'backfillEvidence' => 'mail-12'])
		);
		self::assertSame(
			'Backfill T+46 dagen',
			$guard->bepaalBackfillLabel(date: $entry['date'], registrationMoment: $entry['registrationMoment'])
		);

	}//end testBackfillSixWeeksNeedsReasonAndEvidence()
}//end class
