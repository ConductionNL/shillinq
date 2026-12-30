<?php

/**
 * Unit tests for PaymentTargetLookup.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Payment;

use OCA\Shillinq\Service\Payment\PaymentTargetLookup;
use OCA\Shillinq\Service\Payment\PortalPaymentTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The invoice slug query of a payment target lookup.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Service\Payment\PaymentTargetLookup::class)]
final class PaymentTargetLookupTest extends TestCase {

	/**
	 * The query asks for at most one invoice of the owner with the target id as slug.
	 *
	 * @return void
	 */
	public function testInvoiceSlugQueryScopesToTheOwner(): void {
		$lookup = new PaymentTargetLookup(new stdClass(), 'inv-2026-0042', PortalPaymentTarget::INVOICE);

		self::assertSame(
			['filters' => ['slug' => 'inv-2026-0042', 'customerId' => 'cm-7'], 'limit' => 1],
			$lookup->invoiceSlugQuery(customerMasterId: 'cm-7')
		);

	}//end testInvoiceSlugQueryScopesToTheOwner()
}//end class
