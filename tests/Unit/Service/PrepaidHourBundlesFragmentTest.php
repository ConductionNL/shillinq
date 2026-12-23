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
 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md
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
	 * The fragment only extends RetainerPool and names its change.
	 *
	 * @return void
	 */
	public function testFragmentExtendsOnlyRetainerPool(): void {
		$fragment = $this->load('prepaid-hour-bundles.json');
		self::assertSame('prepaid-hour-bundles', $fragment['_meta']['change']);
		self::assertSame(['RetainerPool'], array_keys($fragment['components']['schemas']));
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
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md#a-prepaid-pool-without-a-price-or-end-date-is-valid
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
		self::assertSame('0.2.0', $schemas['RetainerPool']['version']);
		self::assertSame('0.2.0', $schemas['RetainerDrawdown']['version']);
	}//end testPrepaidPoolNeedsNoEndDateOrPrice()

	/**
	 * A pool without a poolKind reads as periodic, and the base properties, rollover and true-up schemas are untouched.
	 *
	 * @spec openspec/changes/prepaid-hour-bundles/specs/retainer-billing-management/spec.md#existing-pools-stay-periodic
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
}//end class
