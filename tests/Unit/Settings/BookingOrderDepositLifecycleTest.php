<?php

/**
 * Register lifecycle tests for the booking order's deposit transitions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-deposits/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped BookingOrder lifecycle and checks what leaves pending_payment.
 */
final class BookingOrderDepositLifecycleTest extends TestCase {

	/**
	 * Transitions of the BookingOrder lifecycle, keyed by name.
	 *
	 * @return array<string, array{from: string, to: string}>
	 */
	private function transitions(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/register.d/bookings-deposit-to-invoice.json';
		$data = json_decode((string)file_get_contents($file), true);
		$this->assertIsArray($data);
		$lifecycle = $data['components']['schemas']['BookingOrder']['x-openregister-lifecycle'] ?? null;
		$this->assertIsArray($lifecycle, 'BookingOrder declares a lifecycle');
		return $lifecycle['transitions'];

	}//end transitions()

	/**
	 * An order waiting for its deposit can be confirmed, and only to confirmed.
	 *
	 * @return void
	 */
	public function testAnOrderPendingPaymentCanBeConfirmed(): void {
		$transitions = $this->transitions();
		$this->assertSame('pending_payment', $transitions['confirm']['from']);
		$this->assertSame('confirmed', $transitions['confirm']['to']);

	}//end testAnOrderPendingPaymentCanBeConfirmed()

	/**
	 * Confirming is not open to an order that was never priced: a draft has its own transition.
	 *
	 * @return void
	 */
	public function testNoOtherTransitionConfirmsFromPendingPayment(): void {
		$from = [];
		foreach ($this->transitions() as $name => $transition) {
			if ($transition['to'] === 'confirmed') {
				$from[$name] = $transition['from'];
			}
		}

		$this->assertSame(['confirm' => 'pending_payment', 'confirmDirect' => 'draft'], $from);

	}//end testNoOtherTransitionConfirmsFromPendingPayment()

}//end class
