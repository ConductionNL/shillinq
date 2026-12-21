<?php

/**
 * Commercial Activity Cost Scan
 *
 * The daily cross-subsidy check over every active commercial activity
 * (public-sector-task-field-allocation, REQ-WMO-014). Per activity the
 * `CrossSubsidyDetector` checks run over its stored integral cost prices, cost
 * allocations, exemption decision and market benchmarks, and each signal that
 * fires writes one `AlertLog` through `composeAlert` — unless an alert of that
 * type is still open for the activity, so a second run repeats nothing.
 *
 * The turnover-spike check is not run: it compares this year's turnover with
 * last year's, and no stored record carries both.
 *
 * @category Service
 * @package  OCA\Shillinq\Service\PublicSector
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-market-government-separation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Service\PublicSector;

use DateTimeImmutable;
use OCA\Shillinq\Kernel\Contracts\CommercialActivityCostScanInterface;
use OCA\Shillinq\Service\CrossSubsidyDetector;

/**
 * Runs the cross-subsidy checks and logs one alert per new signal.
 *
 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-market-government-separation/spec.md
 */
class CommercialActivityCostScan implements CommercialActivityCostScanInterface {

	/**
	 * The alert states that still count as open: a new alert of the type waits.
	 */
	private const UNRESOLVED_STATES = ['open', 'escalation-due', 'escalated'];

	/**
	 * Constructor.
	 *
	 * @param PublicSectorRecords  $records  Activities, cost prices, allocations, decisions, benchmarks and alerts.
	 * @param CrossSubsidyDetector $detector The cross-subsidy checks.
	 */
	public function __construct(
		private readonly PublicSectorRecords $records,
		private readonly CrossSubsidyDetector $detector,
	) {
	}//end __construct()

	/**
	 * Check every active commercial activity and log the new signals.
	 *
	 * @param string $today Today's date (`Y-m-d`).
	 *
	 * @return array{activities: int, alerts: int, alreadyOpen: int}
	 *
	 * @spec openspec/changes/archive/2026-11-24-public-sector-task-field-allocation/specs/bookkeeping-market-government-separation/spec.md
	 */
	public function run(string $today): array {
		$counts = ['activities' => 0, 'alerts' => 0, 'alreadyOpen' => 0];
		foreach ($this->records->records(schema: 'CommercialActivity', filters: ['state' => 'active']) as $activity) {
			$code = self::activityKey(activity: $activity);
			if (($activity['state'] ?? '') !== 'active' || $code === '') {
				continue;
			}

			$counts['activities']++;
			$open = $this->openAlertTypes(activityKey: $code);
			foreach ($this->signals(activity: $activity, activityKey: $code, today: $today) as $type => $signal) {
				if (isset($open[$type]) === true) {
					$counts['alreadyOpen']++;
					continue;
				}

				$alert = $this->detector->composeAlert(
					alertType: $type,
					subject: ['commercialActivityId' => $code, 'administrationId' => (string)($activity['administrationId'] ?? '')],
					severity: $signal['severity'],
					options: ['detectionContext' => $signal['context']]
				);
				$this->records->create(schema: 'AlertLog', object: array_filter($alert, static fn (mixed $value): bool => $value !== null));
				$counts['alerts']++;
			}
		}//end foreach

		return $counts;

	}//end run()

	/**
	 * The signals that fire for one activity, by alert type.
	 *
	 * @param array<string,mixed> $activity    The activity.
	 * @param string              $activityKey The key its records name it by.
	 * @param string              $today       Today's date.
	 *
	 * @return array<string, array{severity: string, context: array<string,mixed>}>
	 */
	private function signals(array $activity, string $activityKey, string $today): array {
		$prices = $this->costPrices(activityKey: $activityKey);
		$latest = ($prices[0] ?? null);
		$found  = [
			'loss-financing'                     => $this->lossFinancing(prices: $prices),
			'overhead-under-allocation'          => $this->overheadUnderAllocation(latest: $latest),
			'potentiele-overhead-onderschatting' => $this->overheadUnderestimated(prices: $prices),
			'abb-stale'                          => $this->abbStale(activity: $activity, today: $today),
			'manual-override-accumulation'       => $this->manualOverrides(activityKey: $activityKey),
			'bevoordeling-risk'                  => $this->bevoordelingRisk(latest: $latest, scope: ['activityKey' => $activityKey, 'today' => $today]),
		];

		return array_filter($found, static fn (?array $signal): bool => $signal !== null);
	}//end signals()

	/**
	 * The loss-financing signal, or null.
	 *
	 * @param list<array<string,mixed>> $prices The cost prices, most recent first.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function lossFinancing(array $prices): ?array {
		if ($this->detector->detectLossFinancing(ikpHistory: $prices) === true) {
			return ['severity' => 'HIGH', 'context' => ['periods' => array_column($prices, 'period')]];
		}

		return null;
	}//end lossFinancing()

	/**
	 * The overhead-under-allocation signal of the latest cost price, or null.
	 *
	 * @param array<string,mixed>|null $latest The latest cost price, or null.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function overheadUnderAllocation(?array $latest): ?array {
		if ($latest !== null && $this->detector->detectOverheadUnderAllocation(ikp: $latest) === true) {
			return [
				'severity' => 'MEDIUM',
				'context'  => ['period' => (string)($latest['period'] ?? ''), 'totalCost' => (float)($latest['totalCost'] ?? 0)],
			];
		}

		return null;
	}//end overheadUnderAllocation()

	/**
	 * The signal that the overhead of the latest period fell against the one before, or null.
	 *
	 * @param list<array<string,mixed>> $prices The cost prices, most recent first.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function overheadUnderestimated(array $prices): ?array {
		$pair = array_slice($prices, 0, 2);
		if (count($pair) < 2) {
			return null;
		}

		[$latest, $prior] = $pair;
		if ($this->underestimated(latest: $latest, prior: $prior) === false) {
			return null;
		}

		return [
			'severity' => 'MEDIUM',
			'context'  => ['period' => (string)($latest['period'] ?? ''), 'priorPeriod' => (string)($prior['period'] ?? '')],
		];
	}//end overheadUnderestimated()

	/**
	 * Whether the overhead of the latest period fell against the one before while the direct costs did not.
	 *
	 * @param array<string,mixed> $latest The latest cost price.
	 * @param array<string,mixed> $prior  The cost price of the period before.
	 *
	 * @return bool
	 */
	private function underestimated(array $latest, array $prior): bool {
		return $this->detector->detectOverheadOnderschatting(
			directCosts: ['current' => self::directCosts(price: $latest), 'prior' => self::directCosts(price: $prior)],
			overhead: ['current' => self::overhead(price: $latest), 'prior' => self::overhead(price: $prior)]
		) === true;
	}//end underestimated()

	/**
	 * The stale-decision signal of an exempted activity, or null.
	 *
	 * @param array<string,mixed> $activity The activity.
	 * @param string              $today    Today's date.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function abbStale(array $activity, string $today): ?array {
		if (($activity['isExempted'] ?? false) !== true) {
			return null;
		}

		$decision = ($this->records->find(schema: 'AlgemeenBelangBesluit', id: (string)($activity['exemptionDecisionId'] ?? '')) ?? []);
		if ($this->detector->detectAbbStale(activity: $activity, abb: $decision, today: $today) === true) {
			return ['severity' => 'MEDIUM', 'context' => ['nextEvaluation' => (string)($decision['nextEvaluation'] ?? '')]];
		}

		return null;
	}//end abbStale()

	/**
	 * The signal that manual overrides of the automatic allocation pile up, or null.
	 *
	 * @param string $activityKey The key its records name the activity by.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function manualOverrides(string $activityKey): ?array {
		$allocations = $this->records->records(schema: 'ActivityCostAllocation', filters: ['commercialActivityId' => $activityKey]);
		$allocations = array_values(
			array_filter($allocations, static fn (array $row): bool => (string)($row['commercialActivityId'] ?? '') === $activityKey)
		);
		$manual      = count(array_filter($allocations, static fn (array $row): bool => ($row['automaticApplied'] ?? true) === false));
		if ($this->detector->detectManualOverrideAccumulation(manualOverrideCount: $manual, totalAllocations: count($allocations)) === true) {
			return ['severity' => 'LOW', 'context' => ['manual' => $manual, 'total' => count($allocations)]];
		}

		return null;
	}//end manualOverrides()

	/**
	 * The signal that the applied rate favours the activity over the benchmarks, or null.
	 *
	 * @param array<string,mixed>|null $latest The latest cost price, or null.
	 * @param array<string,string>     $scope  The `activityKey` and `today`.
	 *
	 * @return array{severity: string, context: array<string,mixed>}|null
	 */
	private function bevoordelingRisk(?array $latest, array $scope): ?array {
		if ($latest === null || $this->hasRates(price: $latest) === false) {
			return null;
		}

		$benchmarks = $this->recentBenchmarks(activityKey: $scope['activityKey'], today: $scope['today']);
		if ($this->isFavoured(price: $latest, benchmarks: $benchmarks) === false) {
			return null;
		}

		return [
			'severity' => 'HIGH',
			'context'  => ['period' => $this->periodOf(price: $latest), 'appliedRate' => (float)$latest['appliedRate'], 'benchmarks' => count($benchmarks)],
		];
	}//end bevoordelingRisk()

	/**
	 * Whether the price's applied rate favours the activity against the benchmarks.
	 *
	 * @param array<string,mixed>       $price      The cost price, with a numeric applied rate and cost price per unit.
	 * @param list<array<string,mixed>> $benchmarks The recent benchmarks.
	 *
	 * @return bool
	 */
	private function isFavoured(array $price, array $benchmarks): bool {
		return $this->detector->detectBevoordelingRisk(
			appliedRate: (float)$price['appliedRate'],
			costPricePerUnit: (float)$price['costPricePerUnit'],
			benchmarks: $benchmarks
		) === true;
	}//end isFavoured()

	/**
	 * The period a cost price is for, an empty string when it names none.
	 *
	 * @param array<string,mixed> $price The cost price.
	 *
	 * @return string
	 */
	private function periodOf(array $price): string {
		return (string)($price['period'] ?? '');
	}//end periodOf()

	/**
	 * Whether a cost price carries a numeric applied rate and cost price per unit.
	 *
	 * @param array<string,mixed> $price The cost price.
	 *
	 * @return bool
	 */
	private function hasRates(array $price): bool {
		return is_numeric($price['appliedRate'] ?? null) === true && is_numeric($price['costPricePerUnit'] ?? null) === true;
	}//end hasRates()

	/**
	 * The activity's cost prices, most recent period first.
	 *
	 * @param string $activityKey The key the cost prices name the activity by.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function costPrices(string $activityKey): array {
		$prices = array_values(
			array_filter(
				$this->records->records(schema: 'IntegralCostPrice', filters: ['commercialActivityId' => $activityKey]),
				static fn (array $row): bool => (string)($row['commercialActivityId'] ?? '') === $activityKey
			)
		);
		usort($prices, static fn (array $a, array $b): int => strcmp((string)($b['period'] ?? ''), (string)($a['period'] ?? '')));
		return $prices;

	}//end costPrices()

	/**
	 * The activity's market benchmarks of the last twelve months.
	 *
	 * @param string $activityKey The key the benchmarks name the activity by.
	 * @param string $today       Today's date.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function recentBenchmarks(string $activityKey, string $today): array {
		$from = (new DateTimeImmutable($today))->modify('-12 months')->format('Y-m-d');
		$recent = [];
		foreach ($this->records->records(schema: 'MarketBenchmark', filters: ['commercialActivityId' => $activityKey]) as $row) {
			$day = substr((string)($row['referenceDate'] ?? ''), 0, 10);
			if ((string)($row['commercialActivityId'] ?? '') === $activityKey && $day >= $from && $day <= $today) {
				$recent[] = $row;
			}
		}

		return $recent;

	}//end recentBenchmarks()

	/**
	 * The alert types still open for the activity.
	 *
	 * @param string $activityKey The key the alerts name the activity by.
	 *
	 * @return array<string, true>
	 */
	private function openAlertTypes(string $activityKey): array {
		$open = [];
		foreach ($this->records->records(schema: 'AlertLog', filters: ['commercialActivityId' => $activityKey]) as $alert) {
			if ((string)($alert['commercialActivityId'] ?? '') === $activityKey
				&& in_array((string)($alert['status'] ?? 'open'), self::UNRESOLVED_STATES, true) === true
			) {
				$open[(string)($alert['alertType'] ?? '')] = true;
			}
		}

		return $open;

	}//end openAlertTypes()

	/**
	 * The key an activity's records name it by: its code, else its id.
	 *
	 * @param array<string,mixed> $activity The activity.
	 *
	 * @return string
	 */
	private static function activityKey(array $activity): string {
		$code = trim((string)($activity['code'] ?? ''));
		if ($code !== '') {
			return $code;
		}

		return (string)($activity['id'] ?? '');

	}//end activityKey()

	/**
	 * The direct costs of a cost price, in euros.
	 *
	 * @param array<string,mixed> $price The cost price.
	 *
	 * @return float
	 */
	private static function directCosts(array $price): float {
		$components = (array)($price['componenten'] ?? []);
		$direct = 0.0;
		foreach (['directPayrollCost', 'directMaterials', 'directDepreciations'] as $component) {
			$direct += (float)($components[$component] ?? 0);
		}

		return $direct;

	}//end directCosts()

	/**
	 * The overhead of a cost price, in euros.
	 *
	 * @param array<string,mixed> $price The cost price.
	 *
	 * @return float
	 */
	private static function overhead(array $price): float {
		$components = (array)($price['componenten'] ?? []);
		return (float)array_sum(array_map('floatval', (array)($components['indirecteOverhead'] ?? [])));

	}//end overhead()
}//end class
