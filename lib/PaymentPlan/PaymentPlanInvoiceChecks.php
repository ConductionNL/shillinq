<?php

/**
 * Payment Plan Invoice Checks
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The checks on one invoice selected for a payment plan: known and the
 * administration's, the customer's, overdue and with an amount due
 * (receivables-payment-plans, REQ-RPPL-001).
 *
 * @category PaymentPlan
 * @package  OCA\Shillinq\PaymentPlan
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\PaymentPlan;

use OCA\Shillinq\Kernel\Exception\PaymentPlanRefusedException;

/**
 * The checks on one invoice selected for a payment plan.
 *
 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
 */
class PaymentPlanInvoiceChecks {
	/**
	 * Refuse one selected invoice that cannot go on the plan, else give its number.
	 *
	 * @param string              $invoiceId The invoice id.
	 * @param array<string,mixed> $context   The `invoices` by id, the `administrationId`, the `customerId` and `today`.
	 *
	 * @return string The invoice number shown to the customer.
	 *
	 * @throws PaymentPlanRefusedException When the invoice is unknown, another customer's or not overdue.
	 *
	 * @spec openspec/specs/bookkeeping-credit-control-dunning/spec.md
	 */
	public function assertEligible(string $invoiceId, array $context): string {
		$invoice = $this->ownedInvoice(invoiceId: $invoiceId, context: $context);
		$scope   = [
			'number'     => (string)($invoice['invoiceNumber'] ?? $invoiceId),
			'customerId' => $context['customerId'],
			'today'      => $context['today'],
		];
		$this->assertCustomer(invoice: $invoice, scope: $scope);
		$this->assertDue(invoice: $invoice, scope: $scope);

		return $scope['number'];
	}//end assertEligible()

	/**
	 * The selected invoice, refused when it is unknown or another administration's.
	 *
	 * @param string              $invoiceId The invoice id.
	 * @param array<string,mixed> $context   The `invoices` by id and the `administrationId`.
	 *
	 * @return array<string,mixed> The invoice.
	 *
	 * @throws PaymentPlanRefusedException When the invoice cannot be found.
	 */
	private function ownedInvoice(string $invoiceId, array $context): array {
		$invoice = ($context['invoices'][$invoiceId] ?? null);
		if ($invoice === null || (string)($invoice['administrationId'] ?? '') !== $context['administrationId']) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s could not be found.', parameters: [$invoiceId]);
		}

		return $invoice;
	}//end ownedInvoice()

	/**
	 * Refuse an invoice of another customer.
	 *
	 * @param array<string,mixed>  $invoice The invoice.
	 * @param array<string,string> $scope   The invoice `number` and the `customerId`.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the invoice belongs to another customer.
	 */
	private function assertCustomer(array $invoice, array $scope): void {
		if ((string)($invoice['customerId'] ?? '') !== $scope['customerId']) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s belongs to another customer.', parameters: [$scope['number']]);
		}
	}//end assertCustomer()

	/**
	 * Refuse an invoice that is not overdue or has nothing due.
	 *
	 * @param array<string,mixed>  $invoice The invoice.
	 * @param array<string,string> $scope   The invoice `number` and `today`.
	 *
	 * @return void
	 *
	 * @throws PaymentPlanRefusedException When the invoice is not overdue with an amount due.
	 */
	private function assertDue(array $invoice, array $scope): void {
		if ($this->isOverdue(invoice: $invoice, today: $scope['today']) === false || (float)($invoice['amountDue'] ?? 0) <= 0) {
			throw new PaymentPlanRefusedException(template: 'Invoice %1$s is not overdue with an amount due.', parameters: [$scope['number']]);
		}
	}//end assertDue()

	/**
	 * Whether an invoice is overdue, or issued with a due date before today.
	 *
	 * @param array<string,mixed> $invoice The invoice.
	 * @param string              $today   Today as a date.
	 *
	 * @return bool
	 */
	private function isOverdue(array $invoice, string $today): bool {
		$state = (string)($invoice['lifecycleState'] ?? '');
		return $state === 'overdue' || ($state === 'issued' && (string)($invoice['dueDate'] ?? '') < $today);
	}//end isOverdue()
}//end class
