<?php

/**
 * Unit tests for the primaryCurrency field declared on the BankAccount schema.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bookkeeping-multi-currency/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The schema as the app imports it refuses what the scenarios refuse and accepts what they accept.
 */
final class BankAccountPrimaryCurrencyTest extends TestCase {

	/**
	 * A bank account that satisfies the schema, with the given primary currency.
	 *
	 * @param mixed $currency The primaryCurrency value, or the string 'absent' for none.
	 *
	 * @return array<string, mixed>
	 */
	private static function account(mixed $currency): array {
		$account = ['accountName' => 'Test'];
		foreach (array_diff(RegisterSchema::schema('BankAccount')['required'] ?? [], ['accountName', 'primaryCurrency']) as $field) {
			$account[$field] = 'x';
		}

		if ($currency !== 'absent') {
			$account['primaryCurrency'] = $currency;
		}

		return $account;
	}//end account()

	/**
	 * Scenario: Validate primaryCurrency is ISO 4217 compliant.
	 *
	 * @spec openspec/specs/bookkeeping-multi-currency/spec.md#scenario-validate-primarycurrency-is-iso-4217-compliant
	 *
	 * @return void
	 */
	public function testAPrimaryCurrencyThatIsNotAThreeLetterCodeIsRefused(): void {
		$errors = RegisterSchema::errors('BankAccount', self::account('INVALID'));
		$this->assertNotSame([], $errors);
		$this->assertStringContainsString('primaryCurrency', json_encode($errors, JSON_THROW_ON_ERROR));

		$this->assertNotSame([], RegisterSchema::errors('BankAccount', self::account('usd')));
		$this->assertNotSame([], RegisterSchema::errors('BankAccount', self::account('US')));
		$this->assertSame([], RegisterSchema::errors('BankAccount', self::account('USD')));
	}//end testAPrimaryCurrencyThatIsNotAThreeLetterCodeIsRefused()

	/**
	 * Scenario: Allow null primaryCurrency for backward compat.
	 *
	 * @spec openspec/specs/bookkeeping-multi-currency/spec.md#scenario-allow-null-primarycurrency-for-backward-compat
	 *
	 * @return void
	 */
	public function testANullOrMissingPrimaryCurrencyPasses(): void {
		$this->assertSame([], RegisterSchema::errors('BankAccount', self::account(null)));
		$this->assertSame([], RegisterSchema::errors('BankAccount', self::account('absent')));
	}//end testANullOrMissingPrimaryCurrencyPasses()
}//end class
