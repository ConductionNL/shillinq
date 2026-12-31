<?php

/**
 * Supplier Invoice Exception Approval Guard
 *
 * Guards `SupplierInvoice.approveException` (exception -> approved). An invoice
 * in exception is released for payment only when somebody with the exception
 * approver role accepts its three-way-match exception with a motivation, which
 * ExceptionResolutionService records on the match before it moves the invoice
 * under the `three-way-match-acceptance` grant. A PATCH of `statusCode` through
 * the object API carries no grant and no motivation, and is refused. An invoice
 * whose payee was blocked while the exception was open is refused too, with the
 * same message the match guard gives (REQ-AP-002).
 *
 * @category Lifecycle
 * @package  OCA\Shillinq\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\Shillinq\Kernel\Contracts\SupplierInvoiceChecksInterface;
use OCA\Shillinq\Service\ServerWriteAuthority;
use Override;
use Throwable;

/**
 * Lets an invoice leave `exception` only through an accepted three-way-match exception, and never for a blocked payee.
 *
 * @spec openspec/changes/archive/2026-11-17-enforced-schema-authorization/tasks.md#task-2.5
 */
final class SupplierInvoiceExceptionApprovalGuard extends ServerWriteGrantGuard {

	/**
	 * The grant ExceptionResolutionService holds while it releases the invoice.
	 *
	 * @var string
	 */
	public const PURPOSE = 'three-way-match-acceptance';

	/**
	 * Refusal shown to the caller.
	 *
	 * @var string
	 */
	public const MESSAGE = 'An invoice in exception is approved by accepting its three-way-match exception with a motivation.';

	/**
	 * Constructor.
	 *
	 * @param ServerWriteAuthority            $authority    The server-write grants.
	 * @param SupplierInvoiceChecksInterface  $checks       Reads the invoice's payee.
	 */
	public function __construct(
		ServerWriteAuthority $authority,
		private readonly SupplierInvoiceChecksInterface $checks,
	) {
		parent::__construct(authority: $authority);

	}//end __construct()

	/**
	 * Refuse a blocked payee before the acceptance grant is considered.
	 *
	 * @param array<string, mixed> $object The invoice.
	 *
	 * @return string|null The refusal, or null when the payee is not blocked.
	 *
	 * @spec openspec/specs/bookkeeping-accounts-payable-core/spec.md#req-ap-002
	 */
	#[Override]
	protected function refusalBeforeGrant(array $object): string|null {
		try {
			return $this->payeeRefusal(invoice: $object);
		} catch (Throwable) {
			return 'The invoice cannot be approved: its checks could not be completed.';
		}

	}//end refusalBeforeGrant()

	/**
	 * The blocked-payee refusal for the invoice's payee, or null when there is none.
	 *
	 * @param array<string, mixed> $invoice The invoice.
	 *
	 * @return string|null The refusal.
	 */
	private function payeeRefusal(array $invoice): string|null {
		$payee = $this->checks->payee(supplierId: (string)($invoice['supplierId'] ?? ''));
		if ($payee === null) {
			return null;
		}

		return (new BlockedPayeeRefusal())->forPayee(payee: $payee);

	}//end payeeRefusal()
}//end class
