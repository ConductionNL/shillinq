<?php

/**
 * A fresh import gives the LEDGER_AMOUNT_DELTA modifier a real target.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The budget-scenarios register fragment seeds one LedgerGroup, "Liquide middelen", so the worked example of a
 * LEDGER_AMOUNT_DELTA modifier (an amount moved to the bank at a date) has a target on a fresh import.
 *
 * @spec openspec/specs/budget-scenarios/spec.md
 */
#[CoversNothing]
final class BudgetScenarioLiquidityTargetTest extends TestCase {

	/**
	 * Read the fragment as an array.
	 *
	 * @return array<string, mixed>
	 */
	private static function fragment(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/budget-scenarios.json';
		$decoded = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		self::assertIsArray(actual: $decoded);

		return $decoded;
	}//end fragment()

	/**
	 * The fragment seeds exactly one LedgerGroup, the liquid-assets one, on the template administration.
	 *
	 * @return void
	 */
	public function testTheFragmentSeedsTheLiquidAssetsLedgerGroup(): void {
		$objects = self::fragment()['objects'];

		self::assertCount(expectedCount: 1, haystack: $objects);
		self::assertSame(expected: 'LedgerGroup', actual: $objects[0]['@self']['schema']);
		self::assertSame(expected: 'ledger-group-vla-liq', actual: $objects[0]['@self']['slug']);
		self::assertSame(expected: 'Liquide middelen', actual: $objects[0]['name']);
		self::assertSame(expected: 'template', actual: $objects[0]['administrationId']);
		self::assertSame(expected: [['from' => '1000', 'to' => '1099']], actual: $objects[0]['accountRanges']);
	}//end testTheFragmentSeedsTheLiquidAssetsLedgerGroup()

	/**
	 * A LEDGER_AMOUNT_DELTA modifier is one of the offered kinds and points at a LedgerGroup.
	 *
	 * @return void
	 */
	public function testALedgerAmountDeltaTargetsALedgerGroup(): void {
		$properties = self::fragment()['components']['schemas']['BudgetScenarioModifier']['properties'];

		self::assertContains(needle: 'LEDGER_AMOUNT_DELTA', haystack: $properties['modifierType']['enum']);
		self::assertSame(expected: 'LedgerGroup', actual: $properties['targetLedgerGroupId']['$ref']);
	}//end testALedgerAmountDeltaTargetsALedgerGroup()

}//end class
