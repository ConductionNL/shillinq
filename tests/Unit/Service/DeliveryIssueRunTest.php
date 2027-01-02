<?php

/**
 * Unit tests for DeliveryIssueRun.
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
 * @spec openspec/specs/inventory-sales-issue-cogs-trigger/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\DeliveryIssueRun;
use PHPUnit\Framework\TestCase;

/**
 * The state of issuing stock for one delivery: its ids, the moves made and the lines skipped.
 *
 * @covers \OCA\Shillinq\Service\DeliveryIssueRun
 */
class DeliveryIssueRunTest extends TestCase {

	/**
	 * The delivery id comes from the top-level id, else from the object metadata.
	 *
	 * @return void
	 */
	public function testTheDeliveryIdFallsBackToTheObjectMetadata(): void {
		$this->assertSame(expected: 'd-1', actual: (new DeliveryIssueRun(delivery: ['id' => 'd-1', '@self' => ['id' => 'other']]))->deliveryId);
		$this->assertSame(expected: 'd-2', actual: (new DeliveryIssueRun(delivery: ['@self' => ['id' => 'd-2']]))->deliveryId);
		$this->assertSame(expected: '', actual: (new DeliveryIssueRun(delivery: []))->deliveryId);
	}//end testTheDeliveryIdFallsBackToTheObjectMetadata()

	/**
	 * The administration id is trimmed and empty when the delivery names none.
	 *
	 * @return void
	 */
	public function testTheAdministrationIdIsTrimmed(): void {
		$this->assertSame(expected: 'adm-7', actual: (new DeliveryIssueRun(delivery: ['administrationId' => '  adm-7 ']))->administrationId);
		$this->assertSame(expected: '', actual: (new DeliveryIssueRun(delivery: []))->administrationId);
	}//end testTheAdministrationIdIsTrimmed()

	/**
	 * A move counts as issued and is kept; no move counts as skipped.
	 *
	 * @return void
	 */
	public function testMovesAreIssuedAndMissingMovesSkipped(): void {
		$run = new DeliveryIssueRun(delivery: ['id' => 'd-1']);
		$run->countIssue(move: ['article' => 'a-1', 'quantity' => 2]);
		$run->countIssue(move: null);
		$run->countIssue(move: ['article' => 'a-2', 'quantity' => 1]);
		$run->blocked        = 1;
		$run->blockedLines[] = ['line' => 3, 'reason' => 'no stock'];

		$this->assertSame(
			expected: [
				'issued'       => 2,
				'skipped'      => 1,
				'blocked'      => 1,
				'moves'        => [['article' => 'a-1', 'quantity' => 2], ['article' => 'a-2', 'quantity' => 1]],
				'blockedLines' => [['line' => 3, 'reason' => 'no stock']],
			],
			actual: $run->result()
		);
	}//end testMovesAreIssuedAndMissingMovesSkipped()

	/**
	 * A run with nothing counted reports zeros and empty lists.
	 *
	 * @return void
	 */
	public function testAnEmptyRunReportsNothing(): void {
		$this->assertSame(
			expected: ['issued' => 0, 'skipped' => 0, 'blocked' => 0, 'moves' => [], 'blockedLines' => []],
			actual: (new DeliveryIssueRun(delivery: ['id' => 'd-1']))->result()
		);
	}//end testAnEmptyRunReportsNothing()
}//end class
