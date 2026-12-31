<?php

/**
 * Unit tests for PaymentSessionRequest.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Payment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-payment-initiation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Payment;

use OCA\Shillinq\Service\Payment\PaymentSessionRequest;
use PHPUnit\Framework\TestCase;

/**
 * The session request keeps the server-derived values it was built with.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PaymentSessionRequestTest extends TestCase {

	/**
	 * Every value is kept as given.
	 *
	 * @return void
	 */
	public function testEveryValueIsKept(): void {
		$request = new PaymentSessionRequest(
			amount: 121.5,
			currency: 'EUR',
			description: 'INV-2026-0042',
			redirectUrl: 'https://example.test/return',
			webhookUrl: 'https://example.test/webhook',
			method: 'ideal',
			metadata: ['invoiceId' => 'inv-1', 'correlationId' => 'c-9'],
		);

		$this->assertSame(expected: 121.5, actual: $request->amount);
		$this->assertSame(expected: ['EUR', 'INV-2026-0042', 'ideal'], actual: [$request->currency, $request->description, $request->method]);
		$this->assertSame(expected: ['https://example.test/return', 'https://example.test/webhook'], actual: [$request->redirectUrl, $request->webhookUrl]);
		$this->assertSame(expected: ['invoiceId' => 'inv-1', 'correlationId' => 'c-9'], actual: $request->metadata);

	}//end testEveryValueIsKept()

	/**
	 * Without metadata the request carries an empty list.
	 *
	 * @return void
	 */
	public function testMetadataDefaultsToEmpty(): void {
		$request = new PaymentSessionRequest(amount: 1.0, currency: 'EUR', description: 'd', redirectUrl: 'r', webhookUrl: 'w', method: 'ideal');

		$this->assertSame(expected: [], actual: $request->metadata);

	}//end testMetadataDefaultsToEmpty()
}//end class
