<?php

/**
 * Unit tests for PayableRaisedListener.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\Shillinq\Kernel\Contracts\InboundPayableServiceInterface;
use OCA\Shillinq\Listener\PayableRaisedListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only a PayableRaisedEvent reaches the payable service.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Listener\PayableRaisedListener::class)]
final class PayableRaisedListenerTest extends TestCase {

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$payables = $this->createMock(InboundPayableServiceInterface::class);
		$payables->expects(self::never())->method('raise');

		(new PayableRaisedListener(payables: $payables))->handle(new Event());
	}//end testAnotherEventIsIgnored()
}//end class
