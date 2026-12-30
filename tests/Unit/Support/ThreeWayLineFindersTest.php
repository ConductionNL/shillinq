<?php

/**
 * Unit tests for the ThreeWayLineFinders trait.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Support;

use OCA\Shillinq\Support\ThreeWayLineFinders;
use PHPUnit\Framework\TestCase;

/**
 * Opens the trait's private lookups to the test.
 */
final class ThreeWayLineFindersProbe {
	use ThreeWayLineFinders {
		findPoLine as public;
		findGrnLine as public;
		extractProductCategory as public;
		extractGlAccount as public;
	}
}

/**
 * How the three-way match finds the PO and receipt lines of an invoice line,
 * and reads the category and GL account of an order.
 */
final class ThreeWayLineFindersTest extends TestCase {

	/**
	 * The trait under test, through its probe.
	 *
	 * @var ThreeWayLineFindersProbe
	 */
	private ThreeWayLineFindersProbe $finders;

	/**
	 * Build the probe.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->finders = new ThreeWayLineFindersProbe();

	}//end setUp()

	/**
	 * A product code match wins over a line number match.
	 *
	 * @return void
	 */
	public function testThePoLineIsFoundByProductCodeBeforeLineNumber(): void {
		$poLines = [
			['id' => 'a', 'lineNumber' => 1, 'productOrServiceCode' => 'P-1'],
			['id' => 'b', 'lineNumber' => 2, 'productOrServiceCode' => 'P-2'],
		];

		self::assertSame('b', $this->finders->findPoLine($poLines, 'P-2', 1)['id']);
		// Unknown code: the line number decides.
		self::assertSame('a', $this->finders->findPoLine($poLines, 'P-9', 1)['id']);
		// No code at all: the line number decides.
		self::assertSame('b', $this->finders->findPoLine($poLines, '', 2)['id']);

	}//end testThePoLineIsFoundByProductCodeBeforeLineNumber()

	/**
	 * Without a matching code and without a positive line number there is no PO line.
	 *
	 * @return void
	 */
	public function testNoPoLineWithoutAMatch(): void {
		$poLines = [['id' => 'a', 'lineNumber' => 1, 'productOrServiceCode' => 'P-1']];

		self::assertNull($this->finders->findPoLine($poLines, 'P-9', 3));
		self::assertNull($this->finders->findPoLine($poLines, '', 0));
		self::assertNull($this->finders->findPoLine($poLines, '', -1));
		self::assertNull($this->finders->findPoLine([], 'P-1', 1));

	}//end testNoPoLineWithoutAMatch()

	/**
	 * One receipt line for the PO line comes back as it is.
	 *
	 * @return void
	 */
	public function testASingleReceiptLineIsReturnedAsItIs(): void {
		$grn = ['id' => 'g1', 'poLineId' => 'po-1', 'quantityAccepted' => 3, 'quantityReceived' => 4];

		self::assertSame($grn, $this->finders->findGrnLine([$grn, ['poLineId' => 'po-2']], 'po-1'));

	}//end testASingleReceiptLineIsReturnedAsItIs()

	/**
	 * Several partial receipts for one PO line are summed onto the first.
	 *
	 * @return void
	 */
	public function testPartialReceiptsAreSummed(): void {
		$grnLines = [
			['id' => 'g1', 'poLineId' => 'po-1', 'quantityAccepted' => 2, 'quantityReceived' => 2.5],
			['id' => 'g2', 'poLineId' => 'po-2', 'quantityAccepted' => 100, 'quantityReceived' => 100],
			['id' => 'g3', 'poLineId' => 'po-1', 'quantityAccepted' => 1.5, 'quantityReceived' => 2],
			['id' => 'g4', 'poLineId' => 'po-1'],
		];

		$summed = $this->finders->findGrnLine($grnLines, 'po-1');

		self::assertSame('g1', $summed['id']);
		self::assertSame(3.5, $summed['quantityAccepted']);
		self::assertSame(4.5, $summed['quantityReceived']);

	}//end testPartialReceiptsAreSummed()

	/**
	 * No PO line id, or no receipt for it, gives no receipt line.
	 *
	 * @return void
	 */
	public function testNoReceiptLineWithoutAMatch(): void {
		$grnLines = [['id' => 'g1', 'poLineId' => 'po-1']];

		self::assertNull($this->finders->findGrnLine($grnLines, ''));
		self::assertNull($this->finders->findGrnLine($grnLines, 'po-9'));
		self::assertNull($this->finders->findGrnLine([], 'po-1'));

	}//end testNoReceiptLineWithoutAMatch()

	/**
	 * The order's category and GL account come from its first line that has one, trimmed.
	 *
	 * @return void
	 */
	public function testCategoryAndAccountComeFromTheFirstFilledLine(): void {
		$poLines = [
			['productCategory' => '  ', 'glAccount' => ''],
			['productCategory' => ' kantoor ', 'glAccount' => ' 4100 '],
			['productCategory' => 'ict', 'glAccount' => '4200'],
		];

		self::assertSame('kantoor', $this->finders->extractProductCategory($poLines));
		self::assertSame('4100', $this->finders->extractGlAccount($poLines));
		self::assertSame('', $this->finders->extractProductCategory([['glAccount' => '4100']]));
		self::assertSame('', $this->finders->extractGlAccount([]));

	}//end testCategoryAndAccountComeFromTheFirstFilledLine()
}//end class
