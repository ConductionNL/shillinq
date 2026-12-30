<?php

/**
 * BookingInvoiceLifecycleDeclarationTest — the booking order lifecycle declares the invoice and credit note steps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookings-deposit-to-invoice/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the BookingOrder lifecycle of lib/Settings/register.d/bookings-deposit-to-invoice.json.
 */
final class BookingInvoiceLifecycleDeclarationTest extends TestCase {

	/**
	 * The transitions of the BookingOrder lifecycle.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function transitions(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/register.d/bookings-deposit-to-invoice.json';
		$d    = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		return $d['components']['schemas']['BookingOrder']['x-openregister-lifecycle']['transitions'];
	}//end transitions()

	/**
	 * Completing an order is guarded by a real guard method and materialises one Invoice that links back through invoiceId.
	 *
	 * @return void
	 */
	public function testCompleteMaterialisesOneInvoiceLinkedBack(): void {
		$complete = $this->transitions()['complete'];
		$this->assertSame('confirmed', $complete['from']);
		$this->assertSame('completed', $complete['to']);

		[$class, $method] = explode('::', $complete['requires']);
		$this->assertTrue(method_exists($class, $method), 'the guard ' . $complete['requires'] . ' exists');

		$action = $complete['actions'][0];
		$this->assertSame('materialise-final-invoice', $action['action']);
		$this->assertSame('Invoice', $action['actionParameters']['schema']);
		$this->assertSame('invoiceId', $action['actionParameters']['backReferenceField']);
		$this->assertSame('sourceDocumentUri', $action['actionParameters']['idempotencyKey']);
	}//end testCompleteMaterialisesOneInvoiceLinkedBack()

	/**
	 * Cancelling an invoiced order is guarded and materialises one reversing CreditNote against the linked invoice.
	 *
	 * @return void
	 */
	public function testCancelAfterInvoiceMaterialisesOneCreditNote(): void {
		$cancel = $this->transitions()['cancelAfterInvoice'];
		$this->assertSame('completed', $cancel['from']);
		$this->assertSame('cancelled', $cancel['to']);

		[$class, $method] = explode('::', $cancel['requires']);
		$this->assertTrue(method_exists($class, $method), 'the guard ' . $cancel['requires'] . ' exists');

		$action = $cancel['actions'][0];
		$this->assertSame('materialise-reversing-credit-note', $action['action']);
		$this->assertSame('CreditNote', $action['actionParameters']['schema']);
		$this->assertSame('linkedInvoiceId', $action['actionParameters']['backReferenceField']);
		$this->assertSame('linkedInvoiceId', $action['actionParameters']['idempotencyKey']);
	}//end testCancelAfterInvoiceMaterialisesOneCreditNote()

	/**
	 * Cancelling an order that was never invoiced creates no credit note.
	 *
	 * @return void
	 */
	public function testCancelBeforeInvoiceCreatesNoCreditNote(): void {
		$this->assertArrayNotHasKey('actions', $this->transitions()['cancelConfirmed']);
	}//end testCancelBeforeInvoiceCreatesNoCreditNote()
}//end class
