<?php

/**
 * ReceivedQuantitiesTest — accepted quantities per PO line and the receipt lifecycle.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\ReceivedQuantities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\ReceivedQuantities.
 */
#[CoversClass(ReceivedQuantities::class)]
final class ReceivedQuantitiesTest extends TestCase {

	/**
	 * Without PO lines the status is kept.
	 *
	 * @return void
	 */
	public function testNoPoLinesKeepsStatus(): void {
		$received = new ReceivedQuantities();
		$received->add(poLineId: 'l-1', quantityAccepted: 5);

		self::assertNull(actual: $received->lifecycleFor(po: ['statusCode' => 'open'], poLines: []));
	}//end testNoPoLinesKeepsStatus()

	/**
	 * Every line fully accepted (summed, including @self ids) is fully_received.
	 *
	 * @return void
	 */
	public function testFullyReceived(): void {
		$received = new ReceivedQuantities();
		$received->add(poLineId: 'l-1', quantityAccepted: 2);
		$received->add(poLineId: 'l-1', quantityAccepted: '1.0005');
		$received->add(poLineId: 'l-2', quantityAccepted: 4);
		$poLines = [['id' => 'l-1', 'quantityOrdered' => 3], ['@self' => ['id' => 'l-2'], 'quantityOrdered' => 4]];

		self::assertSame(expected: 'fully_received', actual: $received->lifecycleFor(po: ['statusCode' => 'open'], poLines: $poLines));
	}//end testFullyReceived()

	/**
	 * Any accepted quantity short of full is partial_received.
	 *
	 * @return void
	 */
	public function testPartiallyReceived(): void {
		$received = new ReceivedQuantities();
		$received->add(poLineId: 'l-1', quantityAccepted: 2.999);
		$poLines = [['id' => 'l-1', 'quantityOrdered' => 3], ['id' => 'l-2', 'quantityOrdered' => 1]];

		self::assertSame(expected: 'partial_received', actual: $received->lifecycleFor(po: ['statusCode' => 'open'], poLines: $poLines));
	}//end testPartiallyReceived()

	/**
	 * Nothing accepted, an ignored empty PO line id, or an unchanged status yields null.
	 *
	 * @return void
	 */
	public function testNothingReceivedOrUnchangedIsNull(): void {
		$received = new ReceivedQuantities();
		$received->add(poLineId: '', quantityAccepted: 3);
		$poLines = [['id' => 'l-1', 'quantityOrdered' => 3]];

		self::assertNull(actual: $received->lifecycleFor(po: ['statusCode' => 'open'], poLines: $poLines));

		$received->add(poLineId: 'l-1', quantityAccepted: 3);
		self::assertNull(actual: $received->lifecycleFor(po: ['statusCode' => 'fully_received'], poLines: $poLines));
		self::assertSame(expected: 'fully_received', actual: $received->lifecycleFor(po: [], poLines: $poLines));
	}//end testNothingReceivedOrUnchangedIsNull()
}//end class
