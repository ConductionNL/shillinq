<?php

/**
 * Unit tests for BegrotingswijzigingStacker.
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
 * @spec openspec/changes/archive/2026-06-14-bookkeeping-programmabegroting/tasks.md#task-26
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\BegrotingswijzigingStacker;
use PHPUnit\Framework\TestCase;

/**
 * Tests the event-sourced delta stacking (REQ-009, D3).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class BegrotingswijzigingStackerTest extends TestCase {

	/**
	 * The stacker under test.
	 *
	 * @var BegrotingswijzigingStacker
	 */
	private BegrotingswijzigingStacker $stacker;

	/**
	 * Set up the stacker.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->stacker = new BegrotingswijzigingStacker();

	}//end setUp()

	/**
	 * REQ-009 scenario: a vastgestelde wijziging delta stacks onto the basis.
	 *
	 * @return void
	 */
	public function testVastgesteldeWijzigingStacksOntoBasis(): void {
		$basis = [
			['taskFieldCode' => '1.1', 'revenue' => 100.0, 'expenses' => 500.0],
		];
		$wijzigingen = [
			[
				'status' => 'determined',
				'movements' => [
					['taskFieldCode' => '1.1', 'baten_delta' => 50.0, 'lasten_delta' => -100.0],
				],
			],
		];

		$position = $this->stacker->currentStand(basisTaskFields: $basis, wijzigingen: $wijzigingen);
		self::assertSame(150.0, $position['1.1']['revenue']);
		self::assertSame(400.0, $position['1.1']['expenses']);

	}//end testVastgesteldeWijzigingStacksOntoBasis()

	/**
	 * A draft wijziging has no effect on the stand (REQ-009 immutability).
	 *
	 * @return void
	 */
	public function testDraftWijzigingDoesNotStack(): void {
		$basis = [['taskFieldCode' => '1.1', 'revenue' => 100.0, 'expenses' => 500.0]];
		$wijzigingen = [
			[
				'status' => 'draft',
				'movements' => [['taskFieldCode' => '1.1', 'baten_delta' => 999.0, 'lasten_delta' => 999.0]],
			],
		];

		$position = $this->stacker->currentStand(basisTaskFields: $basis, wijzigingen: $wijzigingen);
		self::assertSame(100.0, $position['1.1']['revenue']);
		self::assertSame(500.0, $position['1.1']['expenses']);

	}//end testDraftWijzigingDoesNotStack()

	/**
	 * A reversal (negative delta) nets the stand back exactly (event-sourcing).
	 *
	 * @return void
	 */
	public function testReversalNetsBackExactly(): void {
		$basis = [['taskFieldCode' => '1.1', 'revenue' => 0.0, 'expenses' => 500.0]];
		$wijzigingen = [
			['status' => 'determined', 'movements' => [['taskFieldCode' => '1.1', 'lasten_delta' => 100.0]]],
			['status' => 'determined', 'movements' => [['taskFieldCode' => '1.1', 'lasten_delta' => -100.0]]],
		];

		$position = $this->stacker->currentStand(basisTaskFields: $basis, wijzigingen: $wijzigingen);
		self::assertSame(500.0, $position['1.1']['expenses']);

	}//end testReversalNetsBackExactly()

	/**
	 * The authorizedLasten helper returns the stacked lasten for a taakveldCode (REQ-010).
	 *
	 * @return void
	 */
	public function testAuthorizedLastenStacked(): void {
		$basis = [['taskFieldCode' => '6.1', 'revenue' => 0.0, 'expenses' => 1000.0]];
		$wijzigingen = [
			['status' => 'determined', 'movements' => [['taskFieldCode' => '6.1', 'lasten_delta' => 250.0]]],
		];

		self::assertSame(
			1250.0,
			$this->stacker->authorizedLasten(taskFieldCode: '6.1', basisTaskFields: $basis, wijzigingen: $wijzigingen)
		);
		self::assertSame(
			0.0,
			$this->stacker->authorizedLasten(taskFieldCode: 'unknown', basisTaskFields: $basis, wijzigingen: $wijzigingen)
		);

	}//end testAuthorizedLastenStacked()

	/**
	 * Uncoded basis rows and malformed or uncoded mutaties are ignored; a
	 * mutatie on a taakveld outside the basis opens it at zero.
	 *
	 * @return void
	 */
	public function testMalformedRowsAreIgnoredAndNewTaakveldenOpenAtZero(): void {
		$basis = [
			['taskFieldCode' => '', 'revenue' => 999.0, 'expenses' => 999.0],
			['taskFieldCode' => '1.1', 'revenue' => 10.0, 'expenses' => 20.0],
		];
		$wijzigingen = [
			[
				'status' => 'determined',
				'movements' => [
					'not-a-movement',
					['baten_delta' => 5.0, 'lasten_delta' => 5.0],
					['taskFieldCode' => '7.2', 'baten_delta' => 3.5, 'lasten_delta' => 1.25],
				],
			],
		];

		$position = $this->stacker->currentStand(basisTaskFields: $basis, wijzigingen: $wijzigingen);

		self::assertSame(['1.1', '7.2'], array_keys($position));
		self::assertSame(10.0, $position['1.1']['revenue']);
		self::assertSame(20.0, $position['1.1']['expenses']);
		self::assertSame(3.5, $position['7.2']['revenue']);
		self::assertSame(1.25, $position['7.2']['expenses']);

	}//end testMalformedRowsAreIgnoredAndNewTaakveldenOpenAtZero()

	// phpcs:enable CustomSniffs.Functions.NamedParameters
}//end class
