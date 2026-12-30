<?php

/**
 * Uren Prognose Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Rolling-12-weeks + seasonality prognose service per REQ-URC-002. Computes the
 * forecast year-end total from a 12-week running average over the YTD
 * UrenDagregistratie feed, with month-specific seasonal corrections (e.g. -25%
 * for August, -15% for December summer/winter dips) and explicit vakantie / planned
 * opdracht overrides. Transparent, deterministic model: no ML, readable for a
 * boekhouder (design D3).
 *
 * Confidence interval is computed from the variance of the weekly samples in the
 * 12-week window — a high variance lowers confidence (REQ-URC-002).
 *
 * Model version is stamped on every prognose record so subsequent upgrades are
 * traceable.
 *
 * @category Service
 * @package  OCA\Shillinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-12
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service;

use Psr\Log\LoggerInterface;

/**
 * Computes year-end forecast hours and confidence from a 12-week rolling average.
 *
 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-12
 */
final class HoursForecastService {

	/**
	 * Stamped model version (REQ-URC-002).
	 */
	public const MODEL_VERSION = 'v3.2-12wk-seasonal';

	/**
	 * Rolling window in weeks.
	 */
	private const WINDOW_WEEKS = 12;

	/**
	 * Seasonal factors per ISO month (1..12). 1.0 = neutral, <1.0 = dip.
	 *
	 * August: -25% (summer dip, REQ-URC-002 example).
	 * December: -15% (kerst-vakantie dip).
	 *
	 * @var array<int, float>
	 */
	private const SEASONAL_FACTORS = [
		1 => 1.0,
		2 => 1.0,
		3 => 1.0,
		4 => 1.0,
		5 => 1.0,
		6 => 1.0,
		7 => 0.9,
		8 => 0.75,
		9 => 1.0,
		10 => 1.0,
		11 => 1.0,
		12 => 0.85,
	];

	/**
	 * Construct the service.
	 *
	 * @param LoggerInterface $logger Diagnostics logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Compute a UrenPrognose record for an onderneming, given the YTD daily
	 * tallies and the start month for the remaining-year forecast.
	 *
	 * Inputs:
	 *  - dailyTallies: array<string, float> — keyed by ISO date (Y-m-d), value is
	 *    the day's counted hours (post-cap). Days with 0 hours MAY be omitted; the
	 *    service infers them from the date range when computing the weekly window.
	 *  - asOf: Y-m-d — current date (the prognose is computed forward from here).
	 *  - kalenderjaar: int — target year.
	 *  - lopendeUren: float — current YTD total (typically the result of UrenTallyService::tallyYearToDate).
	 *  - vakanties: array<int, string> — ISO date ranges ("2026-07-15/2026-08-09") that go to 0.
	 *  - geplandeOpdrachten: array<int, array{maand: string, hours: float}> — overrides per maand (YYYY-MM).
	 *
	 * @param array<string, mixed> $input Input bundle.
	 *
	 * @return array<string, mixed> UrenPrognose record shape.
	 *
	 * @spec openspec/changes/archive/2026-06-14-zzp-urencriterium-tracker/tasks.md#task-12
	 */
	public function buildForecast(array $input): array {
		$rate     = $this->weeklyRate(input: $input);
		$perMonth = $this->remainingMonths(input: $input, weekGemiddelde: $rate['weekGemiddelde']);
		$total    = ((float)($input['currentHours'] ?? 0.0) + array_sum($perMonth));
		$this->logForecast(context: ['asOf' => self::asOf(input: $input), 'totalForecast' => $total] + $rate);

		return [
			'modelVersion' => self::MODEL_VERSION,
			'calculatedOn' => gmdate('c'),
			'perMonthPrognose' => $perMonth,
			'vakanties' => array_values(array_map('strval', (array)($input['vakanties'] ?? []))),
			'totalForecast' => $total,
			'kansAchievedNorm' => $this->kansAchievedNorm(totalPrognose: $total, norm: (int)($input['purposeNorm'] ?? 1225), confidence: $rate['confidence']),
			'prognoseConfidence' => $rate['confidence'],
		];

	}//end buildForecast()

	/**
	 * Log a computed forecast with the model version.
	 *
	 * @param array<string, mixed> $context What was computed.
	 *
	 * @return void
	 */
	private function logForecast(array $context): void {
		$this->logger->info('HoursForecastService: prognose computed', ['modelVersion' => self::MODEL_VERSION] + $context);

	}//end logForecast()

	/**
	 * The mean weekly hours of the rolling window before asOf, and how far that mean can be trusted.
	 *
	 * @param array<string, mixed> $input The input bundle.
	 *
	 * @return array{weekGemiddelde: float, confidence: float} The rate.
	 */
	private function weeklyRate(array $input): array {
		$weeklyWindow = $this->bouwWeeklyWindow(dailyTallies: (array)($input['dailyTallies'] ?? []), asOf: self::asOf(input: $input));

		return [
			'weekGemiddelde' => $this->weekGemiddelde(weeklyWindow: $weeklyWindow),
			'confidence'     => $this->confidence(weeklyWindow: $weeklyWindow),
		];

	}//end weeklyRate()

	/**
	 * The day the forecast runs from: the input's asOf, else today.
	 *
	 * @param array<string, mixed> $input The input bundle.
	 *
	 * @return string The date, Y-m-d.
	 */
	private static function asOf(array $input): string {
		return (string)($input['asOf'] ?? gmdate('Y-m-d'));

	}//end asOf()

	/**
	 * The forecast hours of each remaining month of the year.
	 *
	 * @param array<string, mixed> $input          The input bundle.
	 * @param float                $weekGemiddelde The mean weekly hours.
	 *
	 * @return array<string, float> Hours per month.
	 */
	private function remainingMonths(array $input, float $weekGemiddelde): array {
		$asOf = self::asOf(input: $input);

		return $this->perMonthPrognose(
			window: ['asOf' => $asOf, 'calendarYear' => (int)($input['calendarYear'] ?? (int)substr($asOf, 0, 4))],
			plan: [
				'weekGemiddelde'     => $weekGemiddelde,
				'vakanties'          => (array)($input['vakanties'] ?? []),
				'plannedAssignments' => (array)($input['geplandeOpdrachten'] ?? []),
			]
		);

	}//end remainingMonths()

	/**
	 * Build the 12-week (or fewer, when YTD is short) rolling window of weekly
	 * totals ending at asOf.
	 *
	 * @param array<string, float|int> $dailyTallies Daily totals keyed by Y-m-d.
	 * @param string $asOf Reference date.
	 *
	 * @return array<int, float> Weekly totals (oldest → newest).
	 */
	private function bouwWeeklyWindow(array $dailyTallies, string $asOf): array {
		$end = strtotime($asOf);
		if ($end === false) {
			return [];
		}

		$weeks = [];
		for ($w = (self::WINDOW_WEEKS - 1); $w >= 0; $w--) {
			$weekTotal = 0.0;
			for ($d = 0; $d < 7; $d++) {
				$offsetDays = (($w * 7) + $d);
				$date = gmdate('Y-m-d', ($end - ($offsetDays * 86400)));
				$weekTotal += (float)($dailyTallies[$date] ?? 0.0);
			}

			$weeks[] = $weekTotal;
		}

		return $weeks;
	}//end bouwWeeklyWindow()

	/**
	 * Mean of a weekly window. Returns 0.0 when empty.
	 *
	 * @param array<int, float> $weeklyWindow Weekly totals.
	 *
	 * @return float Mean weekly hours.
	 */
	private function weekGemiddelde(array $weeklyWindow): float {
		$n = count($weeklyWindow);
		if ($n === 0) {
			return 0.0;
		}

		return (array_sum($weeklyWindow) / $n);
	}//end weekGemiddelde()

	/**
	 * Confidence score (0-1) from the coefficient of variation of the weekly window.
	 *
	 * Low variance → high confidence. High variance → low confidence. Caps at
	 * [0.5 .. 0.99] for the canonical 12-week model — even very stable inputs
	 * carry some forecasting uncertainty.
	 *
	 * @param array<int, float> $weeklyWindow Weekly totals.
	 *
	 * @return float Confidence in [0.5, 0.99].
	 */
	private function confidence(array $weeklyWindow): float {
		$n = count($weeklyWindow);
		if ($n < 2) {
			return 0.5;
		}

		$mean = $this->weekGemiddelde(weeklyWindow: $weeklyWindow);
		if ($mean <= 0.0) {
			return 0.5;
		}

		$variance = 0.0;
		foreach ($weeklyWindow as $week) {
			$variance += (($week - $mean) ** 2);
		}

		$variance /= $n;
		$stdDev = sqrt($variance);
		$cv = ($stdDev / $mean);
		// 1 - CV, clamped to [0.5, 0.99].
		$score = max(0.5, min(0.99, (1.0 - $cv)));
		return round($score, 2);
	}//end confidence()

	/**
	 * Build the per-resterende-maand prognose with seasonality, vakantie, and
	 * geplande-opdracht overrides applied.
	 *
	 * @param array{asOf: string, calendarYear: int} $window The as-of date (Y-m-d) and the target year.
	 * @param array{weekGemiddelde: float, vakanties: array, plannedAssignments: array} $plan Weekly mean hours, holiday ranges, per-month overrides.
	 *
	 * @return array<string, float> Forecast hours keyed by YYYY-MM.
	 */
	private function perMonthPrognose(array $window, array $plan): array {
		$weekGemiddelde     = (float)$plan['weekGemiddelde'];
		$vakanties          = $plan['vakanties'];
		$plannedAssignments = $plan['plannedAssignments'];
		$asOf         = $window['asOf'];
		$calendarYear = $window['calendarYear'];
		$startTs = strtotime($asOf);
		if ($startTs === false) {
			return [];
		}

		$startMonth = (int)gmdate('n', $startTs);
		$overridesByMonth = self::plannedHoursByMonth(plannedAssignments: $plannedAssignments);

		$holidayMonths = $this->holidayMonths(vakanties: $vakanties);

		$forecast = [];
		for ($m = $startMonth; $m <= 12; $m++) {
			$key = sprintf('%04d-%02d', $calendarYear, $m);
			if (isset($overridesByMonth[$key]) === true) {
				$forecast[$key] = $overridesByMonth[$key];
				continue;
			}

			$forecast[$key] = self::monthHours(month: $m, weekGemiddelde: $weekGemiddelde, holiday: ($holidayMonths[$key] ?? ''));
		}//end for

		return $forecast;
	}//end perMaandPrognose()

	/**
	 * The forecast hours of one month: none in a full holiday month, half in a partial one.
	 *
	 * @param int    $month          The calendar month, 1..12.
	 * @param float  $weekGemiddelde The weekly average hours.
	 * @param string $holiday        'full', 'partial', or '' when the month has no holiday.
	 *
	 * @return float
	 */
	private static function monthHours(int $month, float $weekGemiddelde, string $holiday): float {
		if ($holiday === 'full') {
			return 0.0;
		}

		$seasonal = (self::SEASONAL_FACTORS[$month] ?? 1.0);
		// 4.33 weeks per maand average.
		$monthHours = ($weekGemiddelde * 4.33 * $seasonal);
		if ($holiday === 'partial') {
			$monthHours *= 0.5;
		}

		return round($monthHours, 2);
	}//end monthHours()

	/**
	 * The planned hours per month (YYYY-MM); a later plan for a month replaces
	 * an earlier one, plans without a month are left out.
	 *
	 * @param array<int, mixed> $plannedAssignments The planned assignments.
	 *
	 * @return array<string, float>
	 */
	private static function plannedHoursByMonth(array $plannedAssignments): array {
		$overridesByMonth = [];
		foreach ($plannedAssignments as $assignment) {
			if (is_array($assignment) === false) {
				continue;
			}

			$month = (string)($assignment['month'] ?? '');
			if ($month !== '') {
				$overridesByMonth[$month] = (float)($assignment['hours'] ?? 0);
			}
		}

		return $overridesByMonth;
	}//end plannedHoursByMonth()

	/**
	 * Resolve which months (YYYY-MM) are fully or partially blocked by vakantie ranges.
	 *
	 * @param array<int, string> $vakanties ISO date ranges ("2026-07-15/2026-08-09").
	 *
	 * @return array<string, string> Maand → 'full' | 'partial'.
	 */
	private function holidayMonths(array $vakanties): array {
		$months = [];
		foreach ($vakanties as $range) {
			$bounds = self::rangeBounds(range: $range);
			if ($bounds !== null) {
				$months = self::withRangeMonths(months: $months, bounds: $bounds);
			}
		}

		return $months;
	}//end holidayMonths()

	/**
	 * The start and end timestamps of a 'start/end' vakantie range, or null
	 * when it is not such a range or a date does not parse.
	 *
	 * @param mixed $range The vakantie entry.
	 *
	 * @return array{0:int,1:int}|null
	 */
	private static function rangeBounds(mixed $range): ?array {
		if (is_string($range) === false || str_contains($range, '/') === false) {
			return null;
		}

		[$startStr, $endStr] = explode('/', $range, 2);
		$start = strtotime($startStr);
		$end = strtotime($endStr);
		if ($start === false || $end === false) {
			return null;
		}

		return [$start, $end];
	}//end rangeBounds()

	/**
	 * The month map with every month the range touches marked 'partial' (a
	 * month already marked keeps its mark), and the range's start month marked
	 * 'full' when the range covers all of it.
	 *
	 * @param array<string,string> $months The month map so far.
	 * @param array{0:int,1:int}   $bounds The range's start and end timestamps.
	 *
	 * @return array<string,string>
	 */
	private static function withRangeMonths(array $months, array $bounds): array {
		[$start, $end] = $bounds;
		for ($cursor = $start; $cursor <= $end; $cursor += 86400) {
			$key = gmdate('Y-m', $cursor);
			if (isset($months[$key]) === false) {
				$months[$key] = 'partial';
			}
		}

		// If the entire month is covered, mark full.
		if (self::coversStartMonth(bounds: $bounds) === true) {
			$months[gmdate('Y-m', $start)] = 'full';
		}

		return $months;
	}//end withRangeMonths()

	/**
	 * Whether the range covers the whole calendar month it starts in.
	 *
	 * @param array{0:int,1:int} $bounds The range's start and end timestamps.
	 *
	 * @return bool
	 */
	private static function coversStartMonth(array $bounds): bool {
		[$start, $end] = $bounds;
		$firstOfStartMonth = strtotime(gmdate('Y-m-01', $start));
		$lastOfStartMonth = strtotime(gmdate('Y-m-t', $start));

		return $firstOfStartMonth !== false && $lastOfStartMonth !== false
			&& $start <= $firstOfStartMonth && $end >= $lastOfStartMonth;
	}//end coversStartMonth()

	/**
	 * Estimate the probability the norm is reached given a forecast and confidence.
	 *
	 * Deterministic, transparent formula:
	 *  - if forecast >= norm → confidence (high probability).
	 *  - if forecast >= 0.8 * norm → confidence * 0.5 (around break-even).
	 *  - else → confidence * 0.1 (low).
	 *
	 * @param float $totalPrognose Forecast year-end total.
	 * @param int $norm Applicable doel-norm.
	 * @param float $confidence Confidence score [0.5..0.99].
	 *
	 * @return float Probability in [0.0, 0.99].
	 */
	private function kansAchievedNorm(float $totalPrognose, int $norm, float $confidence): float {
		if ($norm <= 0) {
			return 0.0;
		}

		if ($totalPrognose >= $norm) {
			return round($confidence, 2);
		}

		if ($totalPrognose >= ($norm * 0.8)) {
			return round(($confidence * 0.5), 2);
		}

		return round(($confidence * 0.1), 2);
	}//end kansBehaaldNorm()
}//end class
