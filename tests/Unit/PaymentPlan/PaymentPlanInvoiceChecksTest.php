<?php

/**
 * Unit tests for PaymentPlanInvoiceChecks: an invoice goes on a plan only when
 * it is known, the administration's, the customer's, overdue and has an
 * amount due.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\PaymentPlan
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\PaymentPlan;

use OCA\Shillinq\Kernel\Exception\PaymentPlanRefusedException;
use OCA\Shillinq\PaymentPlan\PaymentPlanInvoiceChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentPlanInvoiceChecks::class)]
#[UsesClass(PaymentPlanRefusedException::class)]
class PaymentPlanInvoiceChecksTest extends TestCase {

	/**
	 * The context of a selection of one invoice.
	 *
	 * @param array<string,mixed> $invoice The invoice fields to override.
	 *
	 * @return array<string,mixed>
	 */
	private function context(array $invoice=[]): array {
		$base = [
			'administrationId' => 'adm-1',
			'customerId'       => 'cus-1',
			'invoiceNumber'    => 'F-1',
			'lifecycleState'   => 'overdue',
			'dueDate'          => '2026-11-01',
			'amountDue'        => 100,
		];
		return [
			'invoices'         => ['inv-1' => array_merge($base, $invoice)],
			'administrationId' => 'adm-1',
			'customerId'       => 'cus-1',
			'today'            => '2026-12-01',
		];
	}//end context()

	/**
	 * An overdue open invoice of the customer gives its number.
	 *
	 * @return void
	 */
	public function testAnOverdueInvoiceOfTheCustomerGivesItsNumber(): void {
		$checks = new PaymentPlanInvoiceChecks();
		self::assertSame('F-1', $checks->assertEligible(invoiceId: 'inv-1', context: $this->context()));
		self::assertSame('F-1', $checks->assertEligible(invoiceId: 'inv-1', context: $this->context(['lifecycleState' => 'issued'])));
	}//end testAnOverdueInvoiceOfTheCustomerGivesItsNumber()

	/**
	 * Every way an invoice cannot go on a plan is refused.
	 *
	 * @return void
	 */
	public function testAnIneligibleInvoiceIsRefused(): void {
		$checks = new PaymentPlanInvoiceChecks();
		$cases  = [
			'unknown'          => [$this->context(), 'inv-2'],
			'other admin'      => [$this->context(['administrationId' => 'adm-2']), 'inv-1'],
			'other customer'   => [$this->context(['customerId' => 'cus-2']), 'inv-1'],
			'not yet due'      => [$this->context(['lifecycleState' => 'issued', 'dueDate' => '2026-12-31']), 'inv-1'],
			'draft'            => [$this->context(['lifecycleState' => 'draft']), 'inv-1'],
			'nothing due'      => [$this->context(['amountDue' => 0]), 'inv-1'],
		];
		foreach ($cases as $label => [$context, $invoiceId]) {
			try {
				$checks->assertEligible(invoiceId: $invoiceId, context: $context);
				self::fail('Refusal expected for: ' . $label);
			} catch (PaymentPlanRefusedException $e) {
				self::assertNotSame('', $e->getMessage(), $label);
			}
		}
	}//end testAnIneligibleInvoiceIsRefused()
}//end class
