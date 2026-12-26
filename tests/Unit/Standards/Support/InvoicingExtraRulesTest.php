<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Support;

use OCA\Shillinq\Standards\Checks\InvoicingExtraChecks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the EN 16931 predicates of the InvoicingExtraRules1 to 3 traits on the
 * host class that uses them, with an invoice that satisfies the rule and one
 * that breaks it.
 *
 * @covers \OCA\Shillinq\Standards\Support\InvoicingExtraRules1
 * @covers \OCA\Shillinq\Standards\Support\InvoicingExtraRules2
 * @covers \OCA\Shillinq\Standards\Support\InvoicingExtraRules3
 * @uses \OCA\Shillinq\Standards\Checks\InvoicingExtraChecks
 * @uses \OCA\Shillinq\Standards\Checks\InvoiceParts
 * @uses \OCA\Shillinq\Support\Cents
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
final class InvoicingExtraRulesTest extends TestCase {

	/**
	 * Call one private static predicate of the host class.
	 *
	 * @param string              $method The predicate name.
	 * @param array<string,mixed> $object The invoice.
	 *
	 * @return bool
	 */
	private function verdict(string $method, array $object): bool {
		return (new \ReflectionMethod(InvoicingExtraChecks::class, $method))->invoke(null, $object);
	}//end verdict()

	/**
	 * Each predicate with an invoice that holds the rule and one that breaks it.
	 *
	 * @return array<string, array{0: string, 1: array<string,mixed>, 2: array<string,mixed>}>
	 */
	public static function rules(): array {
		$line = ['unitCode' => 'C62', 'netPrice' => 10, 'grossPrice' => 12];
		return [
			'BR-11 buyer country' => ['en16931Br11', ['buyerCountryCode' => 'NL'], ['buyerCountryCode' => ' ']],
			'BR-CL-14 country codes' => ['en16931BrCl14', ['buyerCountryCode' => 'NL'], ['buyerCountryCode' => 'nl']],
			'BR-CL-04 currency' => ['en16931BrCl04', ['currency' => 'EUR'], ['currency' => 'EURO']],
			'BR-CL-05 tax currency optional' => ['en16931BrCl05', [], ['taxCurrencyCode' => 'usd']],
			'BR-CL-01 type code' => ['en16931BrCl01', ['invoiceTypeCode' => '380'], ['invoiceTypeCode' => 'abc']],
			'BR-CL-23 unit code' => ['en16931BrCl23', ['invoiceLines' => [$line]], ['invoiceLines' => [['netPrice' => 1]]]],
			'BR-27 net price' => ['en16931Br27', ['invoiceLines' => [$line]], ['invoiceLines' => [['netPrice' => -1]]]],
			'BR-28 gross price' => ['en16931Br28', ['invoiceLines' => [$line]], ['invoiceLines' => [['grossPrice' => -0.5]]]],
			'BR-29 period order' => [
				'en16931Br29',
				['invoicingPeriodStart' => '2026-01-01', 'invoicingPeriodEnd' => '2026-01-31'],
				['invoicingPeriodStart' => '2026-02-01', 'invoicingPeriodEnd' => '2026-01-31'],
			],
			'BR-15 amount due numeric' => ['en16931Br15', [], ['amountDue' => 'abc']],
			'BR-DEC-18 amount due decimals' => ['en16931BrDec18', ['amountDue' => 10.25], ['amountDue' => 10.255]],
			'BR-DEC-16 paid decimals' => ['en16931BrDec16', ['paidAmount' => 5.5], ['paidAmount' => 5.123]],
			'BR-DEC-17 rounding decimals' => ['en16931BrDec17', ['roundingAmount' => 0.01], ['roundingAmount' => 0.001]],
			'BR-DEC-15 tax amount decimals' => ['en16931BrDec15', ['taxAmountAccountingCurrency' => 2.1], ['taxAmountAccountingCurrency' => 2.111]],
			'BR-CO-16 amount due balance' => [
				'en16931BrCo16',
				['amountDue' => 90, 'grossAmount' => 100, 'paidAmount' => 10],
				['amountDue' => 95, 'grossAmount' => 100, 'paidAmount' => 10],
			],
			'BR-53 tax amount in accounting currency' => [
				'en16931Br53',
				['taxCurrencyCode' => 'USD', 'taxAmountAccountingCurrency' => 4],
				['taxCurrencyCode' => 'USD'],
			],
			'BR-CL-16 payment means code' => ['en16931BrCl16', ['paymentMeansTypeCode' => '30'], ['paymentMeansTypeCode' => '9999']],
			'BR-57 deliver to country' => [
				'en16931Br57',
				['deliverToAddress' => 'Straat 1', 'deliverToCountryCode' => 'NL'],
				['deliverToAddress' => 'Straat 1'],
			],
			'BR-IC-12 deliver to country for K' => [
				'en16931BrIc12',
				['vatBreakdown' => [['category' => 'K']], 'deliverToCountryCode' => 'DE'],
				['vatBreakdown' => [['category' => 'K']]],
			],
			'VATDIR art 226(4) buyer VAT prefix' => ['vatdirArt2264', ['buyerVatId' => 'NL123456789B01'], ['buyerVatId' => '123456789']],
		];
	}//end rules()

	/**
	 * A compliant invoice passes and a breaking one fails.
	 *
	 * @param string              $method The predicate.
	 * @param array<string,mixed> $good   An invoice that holds the rule.
	 * @param array<string,mixed> $bad    An invoice that breaks it.
	 *
	 * @return void
	 */
	#[DataProvider('rules')]
	public function testPredicatePassesCompliantAndFailsBreaking(string $method, array $good, array $bad): void {
		$this->assertTrue($this->verdict($method, $good), $method.' accepts a compliant invoice');
		$this->assertFalse($this->verdict($method, $bad), $method.' refuses a breaking invoice');
	}//end testPredicatePassesCompliantAndFailsBreaking()
}
