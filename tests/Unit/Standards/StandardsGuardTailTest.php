<?php

/**
 * The standards checks' malformed-input guards and the rule catalogue's
 * skipping of malformed rule files.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards;

require_once __DIR__ . '/../Shadow/AppFunctionShadows.php';

use OCA\Shillinq\Standards\Checks\FinancialStatementsChecks;
use OCA\Shillinq\Standards\Checks\NationalReportingTailChecks;
use OCA\Shillinq\Standards\Checks\RemainingVatChecks;
use OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks;
use OCA\Shillinq\Standards\Checks\VatChecks;
use OCA\Shillinq\Standards\Checks\VatInvoiceReadings;
use OCA\Shillinq\Standards\Checks\VatLedgerLawReadings as Ledger;
use OCA\Shillinq\Standards\RuleCatalogue;
use OCA\Shillinq\Tests\Unit\Repair\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A group that is not an object, a non-numeric part, a missing date or VAT
 * id, and a size class without thresholds are answered without error; the
 * catalogue skips a rule file that is not a rules object and rules that are
 * not complete objects.
 *
 * @covers \OCA\Shillinq\Standards\Checks\FinancialStatementsChecks
 * @covers \OCA\Shillinq\Standards\Checks\NationalReportingTailChecks
 * @covers \OCA\Shillinq\Standards\Checks\RemainingVatChecks
 * @covers \OCA\Shillinq\Standards\Checks\VatBbvLedgerTailChecks
 * @covers \OCA\Shillinq\Standards\Checks\VatChecks
 * @covers \OCA\Shillinq\Standards\Checks\VatInvoiceReadings
 * @covers \OCA\Shillinq\Standards\Checks\VatLedgerLawReadings
 * @covers \OCA\Shillinq\Standards\RuleCatalogue
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class StandardsGuardTailTest extends TestCase {

	/**
	 * Drop the overrides and the catalogue cache a test built.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		(new ReflectionProperty(RuleCatalogue::class, 'cache'))->setValue(null, null);
		parent::tearDown();

	}//end tearDown()

	/**
	 * Call a private static check.
	 *
	 * @param string $class  The checks class.
	 * @param string $method The check.
	 * @param mixed  ...$args The arguments.
	 *
	 * @return mixed What it answers.
	 */
	private static function check(string $class, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod($class, $method))->invoke(null, ...$args);
	}//end check()

	/**
	 * FEC, NF525 and Portuguese chain records that are not objects fail.
	 *
	 * @return void
	 */
	public function testNonObjectLedgerRecordsFail(): void {
		self::assertFalse(self::check(Ledger::class, 'fecExportFormatOk', ['fecExport' => 'FEC.txt']));
		self::assertFalse(self::check(Ledger::class, 'nf525ClosingOk', ['nf525Closing' => 'closed']));
		self::assertFalse(self::check(Ledger::class, 'ptChainOk', ['ptChain' => 'hash']));

	}//end testNonObjectLedgerRecordsFail()

	/**
	 * A breakdown that is not an object, or has a non-numeric part, does not reconcile.
	 *
	 * @return void
	 */
	public function testAMalformedBreakdownDoesNotReconcile(): void {
		$keys = ['intangible', 'tangible'];
		$total = ['balanceSheet' => ['fixedAssets' => 10]];

		self::assertFalse(self::check(NationalReportingTailChecks::class, 'sumReconciles', ['fixedAssetClasses' => 'n/a'] + $total, 'fixedAssetClasses', $keys, 'balanceSheet', 'fixedAssets'));
		self::assertFalse(self::check(NationalReportingTailChecks::class, 'sumReconciles', ['fixedAssetClasses' => ['intangible' => 4, 'tangible' => 'six']] + $total, 'fixedAssetClasses', $keys, 'balanceSheet', 'fixedAssets'));
		self::assertTrue(self::check(NationalReportingTailChecks::class, 'sumReconciles', ['fixedAssetClasses' => ['intangible' => 4, 'tangible' => 6]] + $total, 'fixedAssetClasses', $keys, 'balanceSheet', 'fixedAssets'));

	}//end testAMalformedBreakdownDoesNotReconcile()

	/**
	 * Without an invoice date the intra-community tax point cannot be met;
	 * without a buyer VAT id there is no other member state.
	 *
	 * @return void
	 */
	public function testMissingVatFieldsFail(): void {
		self::assertFalse(self::check(RemainingVatChecks::class, 'icaTaxPointOk', ['supplyDate' => '2026-03-01']));
		self::assertFalse(self::check(VatInvoiceReadings::class, 'differentMemberState', ['buyerVatId' => '--', 'sellerVatId' => 'NL1']));

	}//end testMissingVatFieldsFail()

	/**
	 * A declared size class the jurisdiction has no thresholds for is not contradicted.
	 *
	 * @return void
	 */
	public function testASizeClassWithoutThresholdsIsConsistent(): void {
		self::assertTrue(self::check(FinancialStatementsChecks::class, 'sizeClassConsistent', ['sizeClass' => 'Micro'], ['small' => [1.0, 1.0, 1.0]], 'micro'));

	}//end testASizeClassWithoutThresholdsIsConsistent()

	/**
	 * Rule files that are not rules objects, and rules that are not complete
	 * objects, are skipped; complete rules are kept.
	 *
	 * @return void
	 */
	public function testMalformedRuleFilesAndRulesAreSkipped(): void {
		(new ReflectionProperty(RuleCatalogue::class, 'cache'))->setValue(null, null);
		$required = (new \ReflectionClassConstant(RuleCatalogue::class, 'REQUIRED_KEYS'))->getValue();
		$good = array_fill_keys($required, 'x');
		$good['id'] = 'GOOD-1';
		$blank = $good;
		$blank[$required[0]] = '';
		$files = [
			json_encode('not an object'),
			json_encode(['rules' => 'none']),
			json_encode(['rules' => [7, $blank, $good]]),
		];
		$reads = 0;
		FunctionShadow::set(
			'file_get_contents',
			static function (string $file) use (&$reads, $files): string {
				return $files[($reads++ % 3)];
			}
		);

		$rules = RuleCatalogue::all();

		self::assertGreaterThan(0, $reads);
		self::assertNotEmpty($rules);
		foreach ($rules as $rule) {
			self::assertSame($good, $rule);
		}

	}//end testMalformedRuleFilesAndRulesAreSkipped()
}//end class
