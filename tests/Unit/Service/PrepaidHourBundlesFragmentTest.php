<?php

/**
 * Unit tests for the prepaid-hour-bundles register fragment.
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
 * @spec openspec/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Verifies the prepaid-hour-bundles fragment adds the prepaid fields to
 * RetainerPool on top of retainer-billing-engine (ADR-037), and that a prepaid
 * pool needs no end date, amount or rate (REQ-RETN-013).
 */
final class PrepaidHourBundlesFragmentTest extends TestCase {
	// PHPUnit assertions take positional ($actual, $expected, $message) arguments;
	// the custom named-parameter sniff does not apply to them.
	// phpcs:disable CustomSniffs.Functions.NamedParameters

	/**
	 * Directory of the register fragments.
	 *
	 * @var string
	 */
	private string $fragmentDir = __DIR__ . '/../../../lib/Settings/register.d';

	/**
	 * Load one fragment as an array.
	 *
	 * @param string $name File name inside register.d.
	 *
	 * @return array<mixed>
	 */
	private function load(string $name): array {
		return json_decode((string) file_get_contents($this->fragmentDir . '/' . $name), true);
	}//end load()

	/**
	 * Merge both fragments the way SettingsService does.
	 *
	 * @return array<mixed> The merged RetainerPool and RetainerDrawdown schemas.
	 */
	private function merged(): array {
		$m = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$m->setAccessible(true);
		$config = $m->invoke(null, $this->load('retainer-billing-engine.json'), $this->load('prepaid-hour-bundles.json'));
		return $config['components']['schemas'];
	}//end merged()

	/**
	 * The fragment extends RetainerPool, adds only the drawdown sources to
	 * RetainerDrawdown (REQ-RETN-015), and names its change.
	 *
	 * @return void
	 */
	public function testFragmentExtendsOnlyRetainerPool(): void {
		$fragment = $this->load('prepaid-hour-bundles.json');
		self::assertSame('prepaid-hour-bundles', $fragment['_meta']['change']);
		self::assertSame(['RetainerPool', 'RetainerDrawdown'], array_keys($fragment['components']['schemas']));
		self::assertSame(['x-shillinq-drawdown-sources'], array_keys($fragment['components']['schemas']['RetainerDrawdown']));
		self::assertArrayHasKey('timeEntryId', $this->merged()['RetainerDrawdown']['properties']);
	}//end testFragmentExtendsOnlyRetainerPool()

	/**
	 * The merged pool carries the prepaid fields next to its original ones.
	 *
	 * @return void
	 */
	public function testMergedPoolHasPrepaidFields(): void {
		$properties = $this->merged()['RetainerPool']['properties'];
		$fields = [
			'poolKind',
			'purchasedHours',
			'bundles',
			'openingBalanceHours',
			'lowBalanceThresholdHours',
			'externalReference',
			'poolId',
			'rolloverPolicy',
		];
		foreach ($fields as $field) {
			self::assertArrayHasKey($field, $properties, $field);
			self::assertNotEmpty($properties[$field]['title'] ?? null, $field . ' has a title');
		}

		self::assertSame(['periodic', 'prepaid'], $properties['poolKind']['enum']);
		self::assertSame('periodic', $properties['poolKind']['default']);
		self::assertSame(['hours'], $properties['bundles']['items']['required']);
	}//end testMergedPoolHasPrepaidFields()

	/**
	 * A prepaid pool in hours needs no end date, amount or rate, and a drawdown no rate or amount.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 * @spec openspec/specs/retainer-billing-management/spec.md#a-prepaid-pool-without-a-price-or-end-date-is-valid
	 * @spec openspec/specs/retainer-billing-management/spec.md#scenario-a-prepaid-pool-without-a-price-or-end-date-is-valid
	 *
	 * @return void
	 */
	public function testPrepaidPoolNeedsNoEndDateOrPrice(): void {
		$schemas = $this->merged();
		foreach (['periodEnd', 'poolAmount', 'retainerRate'] as $field) {
			self::assertNotContains($field, $schemas['RetainerPool']['required'], $field);
		}

		foreach (['drawdownRate', 'drawdownAmount'] as $field) {
			self::assertNotContains($field, $schemas['RetainerDrawdown']['required'], $field);
		}

		self::assertContains('clientId', $schemas['RetainerPool']['required']);
		self::assertContains('timeEntryId', $schemas['RetainerDrawdown']['required']);
		self::assertSame('0.3.0', $schemas['RetainerPool']['version']);
		self::assertSame('0.2.0', $schemas['RetainerDrawdown']['version']);
	}//end testPrepaidPoolNeedsNoEndDateOrPrice()

	/**
	 * A pool without a poolKind reads as periodic, and the base properties, rollover and true-up schemas are untouched.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 * @spec openspec/specs/retainer-billing-management/spec.md#existing-pools-stay-periodic
	 * @spec openspec/specs/retainer-billing-management/spec.md#scenario-existing-pools-stay-periodic
	 *
	 * @return void
	 */
	public function testExistingPoolsStayPeriodic(): void {
		// @e2e retainer-billing-management::existing-pools-stay-periodic
		$base = $this->load('retainer-billing-engine.json')['components']['schemas'];
		$merged = $this->merged();

		self::assertSame('periodic', $merged['RetainerPool']['properties']['poolKind']['default']);
		foreach ($base['RetainerPool']['properties'] as $name => $definition) {
			self::assertSame($definition, $merged['RetainerPool']['properties'][$name], $name . ' is unchanged');
		}

		foreach (['RetainerRollover', 'RetainerTrueUp'] as $schema) {
			self::assertSame($base[$schema], $merged[$schema], $schema . ' behaves as before');
		}
	}//end testExistingPoolsStayPeriodic()

	/**
	 * The merged pool folds the hours of its materialized drawdowns and
	 * materialises the remaining balance and the low-balance flag.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md#requirement-req-retn-014-prepaid-balance-and-low-balance-signal
	 *
	 * @return void
	 */
	public function testMergedPoolDeclaresItsBalance(): void {
		$pool = $this->merged()['RetainerPool'];
		self::assertSame(
			['metric' => 'sum', 'schema' => 'RetainerDrawdown', 'field' => 'hoursOrAmount', 'filters' => ['poolId' => '@self.id', 'status' => 'materialized']],
			$pool['x-openregister-aggregate-refs']['drawnHours']
		);
		foreach (['remainingHours', 'lowBalance'] as $field) {
			$calculation = $pool['x-openregister-calculations'][$field];
			self::assertTrue($calculation['materialise'], $field);
			self::assertSame($field, $calculation['targetField']);
			self::assertTrue($pool['properties'][$field]['readOnly'], $field);
		}

		// The base fragment's aggregations stay next to the new blocks.
		self::assertArrayHasKey('drawdownsByPool', $pool['x-openregister-aggregations']);
	}//end testMergedPoolDeclaresItsBalance()

	/**
	 * The balance scenarios: 60 bought, 55 drawn, threshold 6 is 5 left and low;
	 * 10 bought, 12 drawn is -2 (not clipped); a periodic pool has no balance.
	 *
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 * @spec openspec/specs/retainer-billing-management/spec.md
	 * @spec openspec/specs/retainer-billing-management/spec.md#low-balance-is-signalled
	 * @spec openspec/specs/retainer-billing-management/spec.md#scenario-an-overdrawn-card-is-visible
	 * @spec openspec/specs/retainer-billing-management/spec.md#scenario-low-balance-is-signalled
	 * @spec openspec/specs/retainer-billing-management/spec.md#an-overdrawn-card-is-visible
	 *
	 * @return void
	 */
	public function testTheBalanceFollowsTheScenarios(): void {
		$calculations = $this->merged()['RetainerPool']['x-openregister-calculations'];
		$cases = [
			'low'        => [['poolKind' => 'prepaid', 'purchasedHours' => 60, 'lowBalanceThresholdHours' => 6], 55, 5, true],
			'overdrawn'  => [['poolKind' => 'prepaid', 'purchasedHours' => 10], 12, -2, false],
			'plenty'     => [['poolKind' => 'prepaid', 'purchasedHours' => 40, 'lowBalanceThresholdHours' => 6], null, 40, false],
			'at the bar' => [['poolKind' => 'prepaid', 'purchasedHours' => 16, 'lowBalanceThresholdHours' => 6], 10, 6, true],
			'periodic'   => [['poolKind' => 'periodic', 'purchasedHours' => 5, 'lowBalanceThresholdHours' => 6], 3, null, false],
		];
		foreach ($cases as $name => [$pool, $drawn, $remaining, $low]) {
			$object = $pool + ['@aggregate' => ['drawnHours' => $drawn]];
			self::assertSame($remaining, $this->evaluate($calculations['remainingHours']['expression'], $object), $name);
			self::assertSame($low, $this->evaluate($calculations['lowBalance']['expression'], $object), $name);
		}
	}//end testTheBalanceFollowsTheScenarios()

	/**
	 * Evaluate the JSON-AST operators the balance uses, as OpenRegister's
	 * CalculationEvaluator reads them (numbers compare as numbers, a missing
	 * property is null, `coalesce` takes the first non-null operand).
	 *
	 * @param mixed                $node   The expression node.
	 * @param array<string, mixed> $object The pool, with `@aggregate` injected.
	 *
	 * @return mixed The value.
	 */
	private function evaluate(mixed $node, array $object): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		$operator = array_key_first($node);
		$args = $node[$operator];
		if ($operator === 'lit') {
			return $args;
		}

		if ($operator === 'prop') {
			$value = $object;
			foreach (explode('.', (string) $args) as $segment) {
				if (is_array($value) === false) {
					return null;
				}

				$value = ($value[$segment] ?? null);
			}

			return $value;
		}

		$values = array_map(fn (mixed $arg): mixed => $this->evaluate($arg, $object), $args);
		if ($operator === 'if') {
			return $values[(int) ($values[0] !== true) + 1];
		}

		return match ($operator) {
			'eq'       => $values[0] === $values[1],
			'ne'       => $values[0] !== $values[1],
			'and'      => in_array(false, array_map(static fn (mixed $v): bool => $v === true, $values), true) === false,
			'lte'      => $values[0] <= $values[1],
			'-'        => $values[0] - $values[1],
			'coalesce' => current(array_filter($values, static fn (mixed $v): bool => $v !== null)),
		};
	}//end evaluate()
}//end class
