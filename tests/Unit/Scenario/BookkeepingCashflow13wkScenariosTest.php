<?php

/**
 * Scenario test for the schema scenarios of the bookkeeping-cashflow-13wk spec.
 *
 * The spec scenario was written with the Dutch field names; the schema now uses
 * the English ones (`horizonEnd`, `rolledOn`, `openingBalance`, `businessAccount`
 * and `total`), so the objects below use those.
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
 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The cashflow forecast horizon schema accepts the opening balance breakdown.
 */
final class BookkeepingCashflow13wkScenariosTest extends TestCase {

	/**
	 * A horizon with the opening balance of the scenario.
	 *
	 * @return array<string,mixed>
	 */
	private static function horizon(): array {
		return [
			'horizonId'        => '6f1c1a52-0a7e-4a6e-9a55-1d6a3c1f0b11',
			'enterpriseId'     => 'ent-1',
			'horizonStart'     => '2026-05-25',
			'horizonEnd'       => '2026-08-23',
			'rolledOn'         => '2026-05-25T02:00:00Z',
			'openingBalance'   => [
				'businessAccount'   => 14820.00,
				'savings_goal_vat'  => 3200.00,
				'savings_goal_ib'   => 5800.00,
				'savings_goal_buffer' => 8200.00,
				'total'             => 32020.00,
			],
			'administrationId' => 'adm-1',
			'lifecycleState'   => 'active',
		];
	}//end horizon()

	/**
	 * Scenario: Schema validation accepts opening saldo breakdown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md
	 */
	public function testTheOpeningBalanceBreakdownValidates(): void {
		self::assertSame([], RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: self::horizon()));
	}//end testTheOpeningBalanceBreakdownValidates()

	/**
	 * A breakdown without its total, or a horizon without an administration, is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-cashflow-13wk/spec.md
	 */
	public function testAnIncompleteHorizonIsRefused(): void {
		$withoutTotal = self::horizon();
		unset($withoutTotal['openingBalance']['total']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: $withoutTotal));

		$withoutAdministration = self::horizon();
		unset($withoutAdministration['administrationId']);
		self::assertNotSame([], RegisterSchema::errors(slug: 'CashflowForecastHorizon', object: $withoutAdministration));
	}//end testAnIncompleteHorizonIsRefused()
}//end class
