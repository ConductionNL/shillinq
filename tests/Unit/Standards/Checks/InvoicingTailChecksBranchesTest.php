<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\InvoicingTailChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The structural refusal branches of the EN 16931 tail checks: malformed or
 * empty line and breakdown collections, too many decimals, and a rate on a
 * not-subject (O) allowance.
 *
 * @spec openspec/specs/bookkeeping-rule-engine/spec.md
 */
#[CoversClass(InvoicingTailChecks::class)]
final class InvoicingTailChecksBranchesTest extends TestCase {

	/**
	 * Rule id, invoice and expected verdict.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'lines not a list'                => ['en16931-br-16', ['invoiceLines' => 'x'], false],
			'breakdown not a list'            => ['en16931-br-co-18', ['vatBreakdown' => 'x'], false],
			'no lines to be numeric'          => ['en16931-br-22', ['invoiceLines' => []], false],
			'line quantity not numeric'       => ['en16931-br-22', ['invoiceLines' => [['quantity' => 1], ['quantity' => 'two']]], false],
			'group without category'          => ['en16931-br-47', ['vatBreakdown' => [['category' => 'S'], ['category' => ' ']]], false],
			'group tax amount not numeric'    => ['en16931-br-46', ['vatBreakdown' => [['taxAmount' => 1], ['taxAmount' => 'n/a']]], false],
			'no breakdown to carry category'  => ['en16931-br-47', ['vatBreakdown' => []], false],
			'no breakdown to be numeric'      => ['en16931-br-45', ['vatBreakdown' => []], false],
			'no breakdown to carry a rate'    => ['en16931-br-48', ['vatBreakdown' => []], false],
			'standard group without rate'     => ['en16931-br-48', ['vatBreakdown' => [['category' => 'S']]], false],
			'not-subject group without rate'  => ['en16931-br-48', ['vatBreakdown' => [['category' => 'O']]], true],
			'line amount with 3 decimals'     => ['en16931-br-dec-23', ['invoiceLines' => [['netAmount' => 1.234]]], false],
			'line amount with 2 decimals'     => ['en16931-br-dec-23', ['invoiceLines' => [['netAmount' => 1.23]]], true],
			'group taxable with 3 decimals'   => ['en16931-br-dec-19', ['vatBreakdown' => [['taxableAmount' => 1.234]]], false],
			'allowance with 3 decimals'       => ['en16931-br-dec-01', ['allowances' => [['amount' => 1.234]]], false],
			'not-subject allowance with rate' => ['en16931-br-o-06', ['allowances' => [['vatCategory' => 'S', 'vatRate' => 21], ['vatCategory' => 'O', 'vatRate' => 0]]], false],
			'not-subject allowance blank'     => ['en16931-br-o-06', ['allowances' => [['vatCategory' => 'O', 'vatRate' => ' ']]], true],
		];

	}//end cases()

	/**
	 * Each branch gives its verdict.
	 *
	 * @param string               $ruleId   The rule.
	 * @param array<string, mixed> $invoice  The invoice.
	 * @param bool                 $expected The verdict.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testBranchVerdict(string $ruleId, array $invoice, bool $expected): void {
		$check = InvoicingTailChecks::checks()['ARInvoice'][$ruleId];

		$this->assertSame($expected, $check($invoice));

	}//end testBranchVerdict()
}//end class
