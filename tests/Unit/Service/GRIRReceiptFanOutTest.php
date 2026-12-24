<?php

/**
 * GRIRReceiptFanOutTest — receipt id, line filters and the GRN-shaped copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\GRIRReceiptFanOut;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\GRIRReceiptFanOut.
 */
#[CoversClass(GRIRReceiptFanOut::class)]
final class GRIRReceiptFanOutTest extends TestCase {

	/**
	 * Build a fan-out for a receipt.
	 *
	 * @param array $receipt The receipt.
	 *
	 * @return GRIRReceiptFanOut
	 */
	private static function fanOut(array $receipt): GRIRReceiptFanOut {
		return new GRIRReceiptFanOut(
			administrationId: 'adm-1',
			receipt: $receipt,
			lineSchema: 'ServiceReceiptLine',
			parentField: 'serviceReceiptId',
		);
	}//end fanOut()

	/**
	 * The receipt id comes from id, then @self.id, then empty.
	 *
	 * @return void
	 */
	public function testReceiptIdFallsBackToSelf(): void {
		self::assertSame(expected: 'r-1', actual: self::fanOut(receipt: ['id' => 'r-1', '@self' => ['id' => 'x']])->receiptId());
		self::assertSame(expected: 'r-2', actual: self::fanOut(receipt: ['@self' => ['id' => 'r-2']])->receiptId());
		self::assertSame(expected: '', actual: self::fanOut(receipt: [])->receiptId());
	}//end testReceiptIdFallsBackToSelf()

	/**
	 * Line filters key the receipt by the parent field within the administration.
	 *
	 * @return void
	 */
	public function testLineFilters(): void {
		self::assertSame(
			expected: ['serviceReceiptId' => 'r-1', 'administrationId' => 'adm-1'],
			actual: self::fanOut(receipt: [])->lineFilters(receiptId: 'r-1')
		);
	}//end testLineFilters()

	/**
	 * The GRN-shaped copy fills a blank GRN number and receipt date from receipt fields.
	 *
	 * @return void
	 */
	public function testGrnShapedFillsBlankFields(): void {
		$original = self::fanOut(
			receipt: ['id' => 'r-1', 'grnNumber' => ' ', 'receiptNumber' => 'SR-7', 'periodEnd' => '2026-03-31', 'confirmedAt' => '2026-04-02']
		);
		$shaped   = $original->grnShaped();

		self::assertNotSame(expected: $original, actual: $shaped);
		self::assertSame(expected: 'SR-7', actual: $shaped->receipt['grnNumber']);
		self::assertSame(expected: '2026-03-31', actual: $shaped->receipt['receivedAt']);
		self::assertSame(expected: ' ', actual: $original->receipt['grnNumber']);
		self::assertSame(expected: 'adm-1', actual: $shaped->administrationId);
		self::assertSame(expected: 'ServiceReceiptLine', actual: $shaped->lineSchema);
		self::assertSame(expected: 'serviceReceiptId', actual: $shaped->parentField);
	}//end testGrnShapedFillsBlankFields()

	/**
	 * The receipt date falls back to confirmedAt, then empty, and present fields are kept.
	 *
	 * @return void
	 */
	public function testGrnShapedKeepsPresentFieldsAndFallsBack(): void {
		$confirmed = self::fanOut(receipt: ['grnNumber' => 'GRN-1', 'confirmedAt' => '2026-04-02'])->grnShaped();
		$nothing   = self::fanOut(receipt: ['receivedAt' => '2026-01-01'])->grnShaped();

		self::assertSame(expected: 'GRN-1', actual: $confirmed->receipt['grnNumber']);
		self::assertSame(expected: '2026-04-02', actual: $confirmed->receipt['receivedAt']);
		self::assertSame(expected: '', actual: $nothing->receipt['grnNumber']);
		self::assertSame(expected: '2026-01-01', actual: $nothing->receipt['receivedAt']);
	}//end testGrnShapedKeepsPresentFieldsAndFallsBack()
}//end class
