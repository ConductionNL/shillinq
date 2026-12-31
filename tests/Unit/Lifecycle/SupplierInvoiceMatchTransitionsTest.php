<?php

/**
 * Supplier Invoice Match Guard tests
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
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

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Lifecycle\BlockedPayeeRefusal;
use OCA\Shillinq\Lifecycle\SupplierInvoiceBookingGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-AP-002: a blocked payee's order-linked invoice does not go through the three-way match.
 */
class SupplierInvoiceMatchTransitionsTest extends TestCase {

	/**
	 * The guard over a payee lookup that answers with the given payee.
	 *
	 * @param array<string, mixed>|null $payee The payee, null for an unknown one.
	 *
	 * @return SupplierInvoiceBookingGuard
	 */
	private function guardFor(array|null $payee): SupplierInvoiceBookingGuard {
		$checks = $this->createStub(SupplierInvoiceChecksInterface::class);
		$checks->method('payee')->willReturn($payee);

		return new SupplierInvoiceBookingGuard($checks);

	}//end guardFor()

	/**
	 * An order-linked invoice of a blocked payee.
	 *
	 * @return array<string, mixed>
	 */
	private function invoice(): array {
		return ['id' => 'si-1', 'supplierId' => 'payee-1', 'lines' => [['lineNumber' => 1, 'linkedPoId' => 'po-7']]];

	}//end invoice()

	/**
	 * A blocked payee's invoice is refused on both match transitions, naming the block and its reason.
	 *
	 * @return void
	 */
	public function testABlockedPayeesOrderLinkedInvoiceIsRefused(): void {
		$guard = $this->guardFor(['id' => 'payee-1', 'lifecycleState' => 'blocked', 'paymentBlockReason' => 'credit hold']);

		foreach (['startMatching', 'approveMatched'] as $action) {
			$result = $guard->check($this->invoice(), $action, 'alice');
			$this->assertFalse($result->isAllowed(), $action);
			$this->assertStringContainsString('blocked (credit hold)', (string)$result->getMessage());
		}

		$noReason = $this->guardFor(['id' => 'payee-1', 'lifecycleState' => 'blocked'])->check($this->invoice(), 'startMatching', 'alice');
		$this->assertFalse($noReason->isAllowed());
		$this->assertStringContainsString('its supplier is blocked. Unblock', (string)$noReason->getMessage());

	}//end testABlockedPayeesOrderLinkedInvoiceIsRefused()

	/**
	 * An active payee's invoice goes through as before, and so does one whose payee is not found.
	 *
	 * @return void
	 */
	public function testAnActivePayeesOrderLinkedInvoiceIsLetThrough(): void {
		$active = $this->guardFor(['id' => 'payee-1', 'lifecycleState' => 'active']);
		$this->assertTrue($active->check($this->invoice(), 'startMatching', 'alice')->isAllowed());
		$this->assertTrue($this->guardFor(null)->check($this->invoice(), 'approveMatched', 'alice')->isAllowed());

	}//end testAnActivePayeesOrderLinkedInvoiceIsLetThrough()

	/**
	 * A payee lookup that fails refuses the transition rather than letting a held payee through.
	 *
	 * @return void
	 */
	public function testAFailedPayeeLookupRefuses(): void {
		$checks = $this->createStub(SupplierInvoiceChecksInterface::class);
		$checks->method('payee')->willThrowException(new RuntimeException('down'));

		$result = (new SupplierInvoiceBookingGuard($checks))->check($this->invoice(), 'startMatching', 'alice');

		$this->assertFalse($result->isAllowed());

	}//end testAFailedPayeeLookupRefuses()

	/**
	 * Both match transitions in the register require this guard, and the message is the booking guard's.
	 *
	 * @return void
	 */
	public function testTheMatchTransitionsRequireTheGuardAndShareTheMessage(): void {
		$path = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-purchase-order-3way-01-schemas-and-registers.json';
		$json = json_decode((string)file_get_contents($path), true);
		$transitions = $json['components']['schemas']['SupplierInvoice']['x-openregister-lifecycle']['transitions'];

		foreach (['startMatching', 'approveMatched'] as $action) {
			$this->assertSame(SupplierInvoiceBookingGuard::class, $transitions[$action]['requires'], $action);
		}

		$payee = ['lifecycleState' => 'blocked', 'paymentBlockReason' => 'credit hold'];
		$this->assertNull((new BlockedPayeeRefusal())->forPayee(['lifecycleState' => 'active']));
		$this->assertStringContainsString('(credit hold)', (string)(new BlockedPayeeRefusal())->forPayee($payee));

	}//end testTheMatchTransitionsRequireTheGuardAndShareTheMessage()
}//end class
