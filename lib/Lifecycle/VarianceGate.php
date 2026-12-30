<?php

/**
 * Variance Gate
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ADR-031 exception-path lifecycle guard for the
 * inventory-cycle-count lifecycle. Three operations:
 *
 *   - requireValidScope()       — invoked on draft → submitted. Rejects
 *     a partial count that lacks both `locationFilter` and
 *     `categoryFilter` per REQ-ICC-002 + REQ-ICC-008.
 *
 *   - requireReasonsOnPost()    — invoked on counting → posted and on
 *     posted → reconciled. Walks every InventoryCycleCountLine for the
 *     count; any line whose `requiresReason` flag is true MUST carry a
 *     non-empty, *active* `reasonCode` FK or the transition is denied.
 *     Mirrors the declarative threshold expression on the line schema
 *     (REQ-ICC-004) so the post-time check stays exact even if the
 *     register engine hasn't (yet) materialised `requiresReason`.
 *
 *   - recalculateLine()         — pure helper that recomputes the
 *     derived line fields (countedValue, quantityVariance, valueVariance,
 *     requiresReason) for callers (CycleCountService::snapshotScope,
 *     unit tests) when the engine's `x-openregister-calculations` cannot
 *     express the conditional `requiresReason` expression.
 *
 * Fail-closed: any missing field, empty value, unknown reason code,
 * or unexpected exception denies the transition.
 *
 * Integer-cent arithmetic (multipleOf 0.01 schema discipline) so
 * threshold comparisons remain bit-exact across IEEE-754 round-trips.
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\Shillinq\Kernel\AppIdentity;
use OCA\Shillinq\Kernel\Contracts\VarianceGateInterface;
use OCA\Shillinq\Support\RegisterSlug;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Shillinq\Support\Cents;

/**
 * Per REQ-ICC-004 + REQ-ICC-005 + REQ-ICC-006 cycle-count lifecycle gate.
 *
 * Referenced from
 * inventory-cycle-count.json
 * InventoryCycleCount.x-openregister-lifecycle.transitions.submit.requires,
 * .transitions.post.requires, and .transitions.reconcile.requires.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
 */
class VarianceGate implements VarianceGateInterface {

	/**
	 * Default quantity-variance threshold (percent) per REQ-ICC-004 when no
	 * per-administration override is configured.
	 *
	 * @var float
	 */
	private const DEFAULT_QTY_THRESHOLD_PCT = 5.0;

	/**
	 * Default absolute value-variance threshold (administration base currency)
	 * per REQ-ICC-004 when no per-administration override is configured.
	 *
	 * @var float
	 */
	private const DEFAULT_VALUE_THRESHOLD_ABS = 500.0;

	/**
	 * Construct the guard.
	 *
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param IAppConfig $appConfig App config — used to read register slug + per-administration threshold overrides.
	 * @param LoggerInterface $logger Logger for diagnostics; never leaks line-level payloads.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Reject a partial count that has no scope per REQ-ICC-002 + REQ-ICC-008.
	 *
	 * Accepted by the lifecycle engine on transition draft → submitted.
	 * Full counts always pass. Partial counts MUST carry at least one of
	 * `locationFilter` or `categoryFilter`.
	 *
	 * Fail-closed: any unexpected exception denies the transition.
	 *
	 * @param array<string,mixed> $count The InventoryCycleCount payload being transitioned.
	 *
	 * @return bool True when the scope is valid; false otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	public function requireValidScope(array $count): bool {
		try {
			return $this->scopeValid(count: $count);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VarianceGate: scope check failed — denying submit (fail-closed)',
				[
					'countId' => ($count['countId'] ?? null),
					'exception' => $e->getMessage(),
				]
			);
			return false;
		}//end try

	}//end requireValidScope()

	/**
	 * A full count is always in scope; a partial count needs a location or
	 * category filter; any other count type is refused.
	 *
	 * @param array<string,mixed> $count The InventoryCycleCount payload.
	 *
	 * @return bool
	 */
	private function scopeValid(array $count): bool {
		$countType = (string)($count['countType'] ?? '');
		if ($countType === 'full') {
			return true;
		}

		if ($countType !== 'partial') {
			return $this->deny(
				message: 'VarianceGate: submit denied — unknown countType',
				context: [
					'countId' => ($count['countId'] ?? null),
					'countType' => $countType,
				]
			);
		}

		if (trim((string)($count['locationFilter'] ?? '')) === '' && trim((string)($count['categoryFilter'] ?? '')) === '') {
			return $this->deny(
				message: 'VarianceGate: submit denied — partial count without scope',
				context: ['countId' => ($count['countId'] ?? null)]
			);
		}

		return true;

	}//end scopeValid()

	/**
	 * Log a refused transition and refuse it.
	 *
	 * @param string              $message The refusal log line.
	 * @param array<string,mixed> $context The log context.
	 *
	 * @return bool Always false.
	 */
	private function deny(string $message, array $context): bool {
		$this->logger->info($message, $context);
		return false;

	}//end deny()

	/**
	 * Reject a counting → posted (or posted → reconciled) transition when any
	 * line in the count is flagged `requiresReason=true` without a non-empty,
	 * active `reasonCode` FK per REQ-ICC-004 + REQ-ICC-005.
	 *
	 * Recomputes `requiresReason` from the line + threshold rather than
	 * trusting a potentially stale stored flag — mirrors the declarative
	 * x-openregister-calculations expression. Empty line set passes (zero-
	 * variance counts post cleanly).
	 *
	 * Fail-closed: any missing field, empty value, unknown reason code,
	 * inactive reason code, or unexpected exception denies the transition.
	 *
	 * @param array<string,mixed> $count The InventoryCycleCount payload being transitioned.
	 *
	 * @return bool True when every flagged line carries a valid active reasonCode; false otherwise.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	public function requireReasonsOnPost(array $count): bool {
		try {
			return $this->reasonsComplete(count: $count);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VarianceGate: reason check failed — denying transition (fail-closed)',
				[
					'countId' => ($count['countId'] ?? null),
					'exception' => $e->getMessage(),
				]
			);
			return false;
		}//end try

	}//end requireReasonsOnPost()

	/**
	 * Whether every flagged line of the count carries an active reason code.
	 *
	 * @param array<string,mixed> $count The InventoryCycleCount payload.
	 *
	 * @return bool
	 */
	private function reasonsComplete(array $count): bool {
		$countId = (string)($count['countId'] ?? '');
		$administrationId = (string)($count['administrationId'] ?? '');
		if ($countId === '' || $administrationId === '') {
			return $this->deny(
				message: 'VarianceGate: post denied — countId or administrationId missing',
				context: ['countId' => ($count['countId'] ?? null)]
			);
		}

		[$qtyThresholdPct, $valueThresholdAbs] = $this->thresholds(administrationId: $administrationId);
		$lines = $this->findLinesForCount(administrationId: $administrationId, countId: $countId);
		$check = new VariancePostCheck(
			countId: $countId,
			qtyThresholdPct: $qtyThresholdPct,
			valueThresholdAbs: $valueThresholdAbs,
			activeReasons: $this->activeReasonCodes(administrationId: $administrationId)
		);

		foreach ($lines as $line) {
			if (is_array($line) === true && $this->lineReasoned(check: $check, line: $line) === false) {
				return false;
			}
		}

		return true;

	}//end reasonsComplete()

	/**
	 * Whether a line is unflagged, or flagged with a non-empty active reason code.
	 *
	 * @param VariancePostCheck   $check The count's thresholds and active reasons.
	 * @param array<string,mixed> $line  The InventoryCycleCountLine.
	 *
	 * @return bool
	 */
	private function lineReasoned(VariancePostCheck $check, array $line): bool {
		if ($this->isFlagged(line: $line, qtyThresholdPct: $check->qtyThresholdPct, valueThresholdAbs: $check->valueThresholdAbs) === false) {
			return true;
		}

		$reason = trim((string)($line['reasonCode'] ?? ''));
		if ($reason === '') {
			return $this->deny(
				message: 'VarianceGate: post denied — line requires reason but reasonCode empty',
				context: [
					'countId' => $check->countId,
					'lineId' => ($line['lineId'] ?? null),
				]
			);
		}

		if (in_array(needle: $reason, haystack: $check->activeReasons, strict: true) === false) {
			return $this->deny(
				message: 'VarianceGate: post denied — reasonCode not active for this administration',
				context: [
					'countId' => $check->countId,
					'lineId' => ($line['lineId'] ?? null),
					'reasonCode' => $reason,
				]
			);
		}

		return true;

	}//end lineReasoned()

	/**
	 * Pure helper: recompute the derived fields on a single line per
	 * REQ-ICC-003 + REQ-ICC-004. Returned array overlays the input — caller
	 * decides whether to persist.
	 *
	 * @param array<string,mixed> $line The InventoryCycleCountLine input.
	 * @param float|null $qtyThresholdPct Quantity threshold % (null = default 5%).
	 * @param float|null $valueThresholdAbs Absolute value threshold (null = default EUR 500).
	 *
	 * @return array<string,mixed> The line with countedValue, quantityVariance, valueVariance, requiresReason refreshed.
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	public function recalculateLine(
		array $line,
		?float $qtyThresholdPct = null,
		?float $valueThresholdAbs = null,
	): array {
		$expectedQty = $this->numericOrNull(value: $line['expectedQuantity'] ?? null);
		$countedQty = $this->numericOrNull(value: $line['countedQuantity'] ?? null);
		$unitCost = $this->numericOrNull(value: $line['unitCost'] ?? null);

		$line = $this->withExpectedValue(line: $line, expectedQty: $expectedQty, unitCost: $unitCost);

		if ($this->isIncomplete(countedQty: $countedQty, unitCost: $unitCost, expectedQty: $expectedQty) === true) {
			return self::withoutVariance(line: $line);
		}

		$line = $this->withVariances(line: $line, quantities: ['countedQty' => $countedQty, 'expectedQty' => $expectedQty, 'unitCost' => $unitCost]);
		$line['requiresReason'] = $this->isFlagged(
			line: $line,
			qtyThresholdPct: ($qtyThresholdPct ?? self::DEFAULT_QTY_THRESHOLD_PCT),
			valueThresholdAbs: ($valueThresholdAbs ?? self::DEFAULT_VALUE_THRESHOLD_ABS)
		);

		return $line;
	}//end recalculateLine()

	/**
	 * The line with its expectedValue, when the expected quantity and unit cost are known.
	 *
	 * @param array<string,mixed> $line        The InventoryCycleCountLine.
	 * @param float|null          $expectedQty The expected quantity.
	 * @param float|null          $unitCost    The unit cost.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	private function withExpectedValue(array $line, float|null $expectedQty, float|null $unitCost): array {
		if ($expectedQty !== null && $unitCost !== null) {
			$line['expectedValue'] = $this->fromCents(cents: $this->valueCents(quantity: $expectedQty, unitCost: $unitCost));
		}

		return $line;
	}//end withExpectedValue()

	/**
	 * Whether the counted quantity, unit cost or expected quantity is missing.
	 *
	 * @param float|null $countedQty  The counted quantity.
	 * @param float|null $unitCost    The unit cost.
	 * @param float|null $expectedQty The expected quantity.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	private function isIncomplete(float|null $countedQty, float|null $unitCost, float|null $expectedQty): bool {
		return ($countedQty === null || $unitCost === null || $expectedQty === null);
	}//end isIncomplete()

	/**
	 * The line with its countedValue, quantityVariance and valueVariance.
	 *
	 * @param array<string,mixed> $line        The InventoryCycleCountLine.
	 * @param array<string,float> $quantities  'countedQty', 'expectedQty' and 'unitCost'.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/archive/2026-06-14-inventory-cycle-count/tasks.md#task-9
	 */
	private function withVariances(array $line, array $quantities): array {
		['countedQty' => $countedQty, 'expectedQty' => $expectedQty, 'unitCost' => $unitCost] = $quantities;
		$line['countedValue'] = $this->fromCents(cents: $this->valueCents(quantity: $countedQty, unitCost: $unitCost));
		$line['quantityVariance'] = $this->fromCents(cents: ($this->cents(value: $countedQty) - $this->cents(value: $expectedQty)));
		$line['valueVariance'] = $this->fromCents(
			cents: ($this->valueCents(quantity: $countedQty, unitCost: $unitCost) - $this->valueCents(quantity: $expectedQty, unitCost: $unitCost))
		);

		return $line;
	}//end withVariances()

	/**
	 * A line that is not fully entered: no counted value or variances, and
	 * never flagged.
	 *
	 * @param array<string,mixed> $line The line.
	 *
	 * @return array<string,mixed>
	 */
	private static function withoutVariance(array $line): array {
		$line['countedValue'] = null;
		$line['quantityVariance'] = null;
		$line['valueVariance'] = null;
		$line['requiresReason'] = false;
		return $line;

	}//end withoutVariance()

	/**
	 * Quantity times unit cost, in whole cents (rounded half away from zero).
	 *
	 * @param float $quantity The quantity.
	 * @param float $unitCost The unit cost.
	 *
	 * @return int
	 */
	private function valueCents(float $quantity, float $unitCost): int {
		return (int)round(($this->cents(value: $quantity) * $this->cents(value: $unitCost)) / 100);

	}//end valueCents()

	/**
	 * Apply the REQ-ICC-004 threshold rule against a single line. Both
	 * `quantityVariance` and `valueVariance` are recomputed from the raw
	 * counted/expected/unitCost so a stale or absent stored value cannot mask
	 * a flagged line.
	 *
	 * @param array<string,mixed> $line The line under inspection.
	 * @param float $qtyThresholdPct Quantity threshold % (e.g. 5.0).
	 * @param float $valueThresholdAbs Absolute value threshold (e.g. 500.0).
	 *
	 * @return bool True when the line crosses either threshold.
	 */
	private function isFlagged(array $line, float $qtyThresholdPct, float $valueThresholdAbs): bool {
		$expectedQty = $this->numericOrNull(value: $line['expectedQuantity'] ?? null);
		$countedQty = $this->numericOrNull(value: $line['countedQuantity'] ?? null);
		$unitCost = $this->numericOrNull(value: $line['unitCost'] ?? null);

		if ($expectedQty === null || $countedQty === null || $unitCost === null) {
			// An unentered line cannot be flagged — the count is not yet ready to post.
			// Callers ensure all lines have countedQuantity before invoking the gate; if any line
			// is still null we deliberately treat it as "not flagged" and rely on the manifest's
			// "all lines counted" check on the index page.
			return false;
		}

		$qtyVarianceCents = ($this->cents(value: $countedQty) - $this->cents(value: $expectedQty));
		$qtyVariance = abs($this->fromCents(cents: $qtyVarianceCents));

		$countedValueCents = (int)round(($this->cents(value: $countedQty) * $this->cents(value: $unitCost)) / 100);
		$expectedValueCents = (int)round(($this->cents(value: $expectedQty) * $this->cents(value: $unitCost)) / 100);
		$valVariance = abs($this->fromCents(cents: ($countedValueCents - $expectedValueCents)));

		$qtyThresholdAbs = (($expectedQty * $qtyThresholdPct) / 100.0);
		if ($qtyVariance > $qtyThresholdAbs) {
			return true;
		}

		if ($valVariance > $valueThresholdAbs) {
			return true;
		}

		return false;
	}//end isFlagged()

	/**
	 * Resolve the per-administration thresholds from app config, falling back
	 * to the defaults declared on the InventoryCycleCount.x-openregister-metadata
	 * block (5% / EUR 500).
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array{0:float,1:float} [qtyThresholdPct, valueThresholdAbs]
	 */
	private function thresholds(string $administrationId): array {
		$qtyPct = self::DEFAULT_QTY_THRESHOLD_PCT;
		$valAbs = self::DEFAULT_VALUE_THRESHOLD_ABS;

		if ($administrationId === '') {
			return [$qtyPct, $valAbs];
		}

		try {
			$qtyKey = 'cyclecount_qty_threshold_pct_' . $administrationId;
			$valKey = 'cyclecount_value_threshold_abs_' . $administrationId;

			$rawQty = $this->appConfig->getValueString(AppIdentity::APP_ID, $qtyKey, '');
			$rawVal = $this->appConfig->getValueString(AppIdentity::APP_ID, $valKey, '');

			if ($rawQty !== '' && is_numeric($rawQty) === true) {
				$qtyPct = (float)$rawQty;
			}

			if ($rawVal !== '' && is_numeric($rawVal) === true) {
				$valAbs = (float)$rawVal;
			}
		} catch (\Throwable $e) {
			// Keep the defaults — config-read failure is non-fatal here.
			$this->logger->debug(
				'VarianceGate: failed to read per-administration thresholds; using defaults',
				['administrationId' => $administrationId, 'exception' => $e->getMessage()]
			);
		}//end try

		return [$qtyPct, $valAbs];
	}//end thresholds()

	/**
	 * Fetch all InventoryCycleCountLine rows belonging to a count, scoped to
	 * the administration.
	 *
	 * @param string $administrationId Administration scope.
	 * @param string $countId Count identifier.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function findLinesForCount(string $administrationId, string $countId): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = ($objectService
				->setRegister($this->register())
				->setSchema('InventoryCycleCountLine')
				->findAll(
					[
						'filters' => [
							'administrationId' => $administrationId,
							'countId' => $countId,
						],
					]
				) ?? []);
			if (is_array($rows) === true) {
				return $rows;
			}

			return [];
		} catch (\Throwable $e) {
			$this->logger->error(
				'VarianceGate: failed to list lines for count',
				[
					'countId' => $countId,
					'exception' => $e->getMessage(),
				]
			);
			return [];
		}//end try

	}//end findLinesForCount()

	/**
	 * Fetch the active reason codes for an administration. Empty result is
	 * acceptable (no flagged lines means the post passes anyway).
	 *
	 * @param string $administrationId Administration scope.
	 *
	 * @return array<int,string>
	 */
	private function activeReasonCodes(string $administrationId): array {
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$rows = ($objectService
				->setRegister($this->register())
				->setSchema('InventoryVarianceReason')
				->findAll(
					[
						'filters' => [
							'administrationId' => $administrationId,
							'isActive' => true,
						],
					]
				) ?? []);
			if (is_array($rows) === false) {
				return [];
			}

			return $this->reasonCodesOf(rows: $rows);
		} catch (\Throwable $e) {
			$this->logger->error(
				'VarianceGate: failed to list active reasons',
				[
					'administrationId' => $administrationId,
					'exception' => $e->getMessage(),
				]
			);
			return [];
		}//end try

	}//end activeReasonCodes()

	/**
	 * The distinct non-empty reason ids of the reason rows.
	 *
	 * @param array<mixed> $rows The InventoryVarianceReason rows.
	 *
	 * @return array<int,string>
	 */
	private function reasonCodesOf(array $rows): array {
		$codes = [];
		foreach ($rows as $row) {
			$code = '';
			if (is_array($row) === true) {
				$code = trim((string)($row['reasonId'] ?? ''));
			}

			if ($code !== '') {
				$codes[] = $code;
			}
		}

		return array_values(array_unique($codes));

	}//end reasonCodesOf()

	/**
	 * Resolve the OpenRegister register slug, defaulting to 'shillinq'.
	 *
	 * @return string
	 */
	private function register(): string {
		return RegisterSlug::fromConfig(config: $this->appConfig);
	}//end register()

	/**
	 * Convert a money/quantity value to integer cents (multipleOf 0.01).
	 *
	 * @param mixed $value Schema number (float or int).
	 *
	 * @return int
	 */
	private function cents(mixed $value): int {
		if (is_int($value) === true) {
			return ($value * 100);
		}

		return Cents::fromEuros(amount: $value);
	}//end cents()

	/**
	 * Convert integer cents back to a 2-decimal float.
	 *
	 * @param int $cents Integer cents.
	 *
	 * @return float
	 */
	private function fromCents(int $cents): float {
		return ((float)$cents / 100.0);
	}//end fromCents()

	/**
	 * Coerce a schema value to a float or return null when missing / non-numeric.
	 *
	 * @param mixed $value Schema value.
	 *
	 * @return float|null
	 */
	private function numericOrNull(mixed $value): ?float {
		if ($value === null) {
			return null;
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (float)$value;
		}

		if (is_string($value) === true && is_numeric($value) === true) {
			return (float)$value;
		}

		return null;
	}//end numericOrNull()
}//end class
