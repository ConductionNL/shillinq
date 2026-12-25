<?php

/**
 * PurchaseOrderTransitionTest — a purchase order transition names its failure messages and log context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Controller;

use OCA\Shillinq\Controller\PurchaseOrderTransition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers OCA\Shillinq\Controller\PurchaseOrderTransition.
 */
#[CoversClass(PurchaseOrderTransition::class)]
final class PurchaseOrderTransitionTest extends TestCase {

	/**
	 * Purchase order, administration and transition are kept as given.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKept(): void {
		$transition = new PurchaseOrderTransition(purchaseOrderId: 'po-1', administrationId: 'adm-1', transition: 'send');

		self::assertSame(expected: 'po-1', actual: $transition->purchaseOrderId);
		self::assertSame(expected: 'adm-1', actual: $transition->administrationId);
		self::assertSame(expected: 'send', actual: $transition->transition);
	}//end testConstructedValuesAreKept()

	/**
	 * Each transition has its own log line and user-facing error.
	 *
	 * @return void
	 */
	public function testFailureMessagesFollowTheTransition(): void {
		$send = new PurchaseOrderTransition(purchaseOrderId: 'po-1', administrationId: 'adm-1', transition: 'send');
		$peppol = new PurchaseOrderTransition(purchaseOrderId: 'po-1', administrationId: 'adm-1', transition: 'peppol');
		$email = new PurchaseOrderTransition(purchaseOrderId: 'po-1', administrationId: 'adm-1', transition: 'email');

		self::assertSame(expected: 'PurchaseOrderController: failed to advance purchase order', actual: $send->failureLog());
		self::assertSame(expected: 'Could not advance purchase order', actual: $send->failureError());
		self::assertSame(expected: 'PurchaseOrderController: Peppol transmission failed', actual: $peppol->failureLog());
		self::assertSame(expected: 'Could not transmit purchase order', actual: $peppol->failureError());
		self::assertSame(expected: 'PurchaseOrderController: PDF+email transmission failed', actual: $email->failureLog());
		self::assertSame(expected: 'Could not transmit purchase order', actual: $email->failureError());
	}//end testFailureMessagesFollowTheTransition()

	/**
	 * The log context names the order, the administration and the failure message.
	 *
	 * @return void
	 */
	public function testLogContextNamesOrderAdministrationAndFailure(): void {
		$transition = new PurchaseOrderTransition(purchaseOrderId: 'po-1', administrationId: 'adm-1', transition: 'send');

		self::assertSame(
			expected: ['purchaseOrderId' => 'po-1', 'administrationId' => 'adm-1', 'exception' => 'boom'],
			actual: $transition->logContext(exception: new RuntimeException('boom'))
		);
	}//end testLogContextNamesOrderAdministrationAndFailure()
}//end class
