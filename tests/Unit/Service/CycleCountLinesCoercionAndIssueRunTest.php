<?php

/**
 * Unit tests for CycleCountLines value coercion and the delivery issue run tally.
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

use OCA\Shillinq\Service\CycleCountLines;
use OCA\Shillinq\Service\DeliveryIssueRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CycleCountLines::numericOrNull, ::numericOrZero, ::fromCents,
 * and DeliveryIssueRun::countIssue.
 */
class CycleCountLinesCoercionAndIssueRunTest extends TestCase {

	/**
	 * Numbers and numeric strings coerce to a float; anything else is null.
	 *
	 * @return void
	 */
	public function testNumericOrNullAcceptsOnlyNumbers(): void {
		$lines = new CycleCountLines();

		$this->assertSame(5.0, $lines->numericOrNull(5));
		$this->assertSame(2.5, $lines->numericOrNull('2.5'));
		$this->assertSame(0.0, $lines->numericOrNull(0));
		$this->assertNull($lines->numericOrNull(null));
		$this->assertNull($lines->numericOrNull(''));
		$this->assertNull($lines->numericOrNull('abc'));
		$this->assertNull($lines->numericOrNull([1]));
	}//end testNumericOrNullAcceptsOnlyNumbers()

	/**
	 * What is not a number counts as zero.
	 *
	 * @return void
	 */
	public function testNumericOrZeroFallsBackToZero(): void {
		$lines = new CycleCountLines();

		$this->assertSame(7.25, $lines->numericOrZero('7.25'));
		$this->assertSame(0.0, $lines->numericOrZero(null));
		$this->assertSame(0.0, $lines->numericOrZero('n/a'));
	}//end testNumericOrZeroFallsBackToZero()

	/**
	 * Cents convert back to euros.
	 *
	 * @return void
	 */
	public function testFromCentsGivesEuros(): void {
		$lines = new CycleCountLines();

		$this->assertSame(12.34, $lines->fromCents(1234));
		$this->assertSame(-0.5, $lines->fromCents(-50));
		$this->assertSame(0.0, $lines->fromCents(0));
	}//end testFromCentsGivesEuros()

	/**
	 * A move counts as issued and is kept; a null move counts as skipped and is not.
	 *
	 * @return void
	 */
	public function testCountIssueTalliesMovesAndSkips(): void {
		$run = new DeliveryIssueRun(['id' => 'd-1', 'administrationId' => ' adm ']);

		$run->countIssue(['sku' => 'A', 'quantity' => 2]);
		$run->countIssue(null);
		$run->countIssue(['sku' => 'B', 'quantity' => 1]);
		$run->countIssue(null);
		$run->countIssue(null);

		$this->assertSame(2, $run->issued);
		$this->assertSame(3, $run->skipped);
		$this->assertSame([['sku' => 'A', 'quantity' => 2], ['sku' => 'B', 'quantity' => 1]], $run->moves);
		$this->assertSame('d-1', $run->deliveryId);
		$this->assertSame('adm', $run->administrationId);
	}//end testCountIssueTalliesMovesAndSkips()

	/**
	 * The delivery id falls back to the @self id, and is empty when neither is there.
	 *
	 * @return void
	 */
	public function testTheDeliveryIdFallsBackToTheSelfId(): void {
		$this->assertSame('uuid-9', (new DeliveryIssueRun(['@self' => ['id' => 'uuid-9']]))->deliveryId);
		$this->assertSame('', (new DeliveryIssueRun([]))->deliveryId);
	}//end testTheDeliveryIdFallsBackToTheSelfId()
}//end class
