<?php

/**
 * Unit tests for the PaymentRun schema's payment lines in the accounts-payable fragment.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/accounts-payable-consolidation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * A PaymentRun holds at least one payment line, and each line names the payee, the creditor IBAN, the amount and the AP transaction.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PaymentRunLinesSchemaTest extends TestCase {

	/**
	 * The PaymentRun schema from the accounts-payable fragment.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function paymentRun(): array {
		$file = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-accounts-payable-core.json';
		$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		self::assertArrayHasKey('PaymentRun', $data['components']['schemas']);
		return $data['components']['schemas']['PaymentRun'];
	}//end paymentRun()

	/**
	 * Each payment line carries the payee, the creditor IBAN, the amount, the remittance info and the AP transaction reference.
	 *
	 * @return void
	 */
	public function testEachLineCarriesPayeeIbanAmountRemittanceAndApReference(): void {
		$lines = $this->paymentRun()['properties']['paymentLines'];

		self::assertSame('array', $lines['type']);
		self::assertSame(1, $lines['minItems']);
		foreach (['payeeId', 'creditorIban', 'amount', 'remittanceInfo', 'apTransactionRef'] as $key) {
			self::assertArrayHasKey($key, $lines['items']['properties'], $key);
		}

		// The line must name who is paid, where, how much and which AP transaction it settles.
		foreach (['payeeId', 'creditorIban', 'amount', 'apTransactionRef'] as $key) {
			self::assertContains($key, $lines['items']['required'], $key);
		}

		// Remittance info is optional (nullable), the other four are mandatory.
		self::assertNotContains('remittanceInfo', $lines['items']['required']);
		self::assertSame('number', $lines['items']['properties']['amount']['type']);
		self::assertSame(0, $lines['items']['properties']['amount']['minimum']);
	}//end testEachLineCarriesPayeeIbanAmountRemittanceAndApReference()

	/**
	 * The run's total amount is a required, non-negative number next to its payment lines.
	 *
	 * @return void
	 */
	public function testTotalAmountIsARequiredNonNegativeNumber(): void {
		$schema = $this->paymentRun();

		self::assertSame('number', $schema['properties']['totalAmount']['type']);
		self::assertSame(0, $schema['properties']['totalAmount']['minimum']);
		self::assertContains('totalAmount', $schema['required']);
		self::assertContains('paymentLines', $schema['required']);
	}//end testTotalAmountIsARequiredNonNegativeNumber()
}//end class
