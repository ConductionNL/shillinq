<?php

/**
 * Tests for PurchaseCostRows.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger;

use OCA\Shillinq\Service\Ledger\DeductibleShareSplitter;
use OCA\Shillinq\Service\Ledger\PurchaseCostRows;
use OCA\Shillinq\Service\Vat\VatLineStamper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\Shillinq\Support\Cents;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The cost rows, VAT groups and reverse-charge totals of a purchase invoice.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PurchaseCostRows::class)]
#[UsesClass(Cents::class)]
final class PurchaseCostRowsTest extends TestCase {

	/**
	 * Rows over a stamper that knows code 'H' (21 percent) and 'RC' (reverse-charged).
	 *
	 * @param array<string,mixed>|null $splitOverride Replaces the splitter's answer.
	 *
	 * @return PurchaseCostRows
	 */
	private function rows(?array $splitOverride = null): PurchaseCostRows {
		$vat = $this->createMock(VatLineStamper::class);
		$vat->method('purchaseTariff')->willReturnCallback(static fn (array $line): string => (string)$line['tariff']);
		$vat->method('isReverseCharge')->willReturnCallback(static fn (string $code): bool => $code === 'RC');
		$vat->method('ratePercentage')->willReturn(21.0);
		$vat->method('vatCents')->willReturnCallback(static fn (int $baseCents, mixed $rate): float => ($baseCents * 0.21));
		$vat->method('stamp')->willReturn([]);
		$vat->method('selfAssessedVatCents')->willReturnCallback(
			static function (array $line, int $baseCents): ?float {
				if ($line['tariff'] === 'RC') {
					return ($baseCents * 0.21);
				}

				return null;
			}
		);

		$shares = $this->createMock(DeductibleShareSplitter::class);
		$shares->method('percentage')->willReturn(100.0);
		$shares->method('split')->willReturnCallback(
			static fn (array $costLine, mixed $percentage, mixed $vatCents): array => ($splitOverride ?? [
				'lines' => [$costLine],
				'base' => $costLine['cents'],
				'vat' => $vatCents,
				'privateVat' => 0,
			])
		);

		return new PurchaseCostRows(vat: $vat, shares: $shares);
	}//end rows()

	/**
	 * Lines of one tariff add up in one group; a reverse-charged line adds to the reverse totals instead.
	 *
	 * @return void
	 */
	public function testGroupsPerTariffAndCollectsReverseCharge(): void {
		$result = $this->rows()->collect(
			invoiceLines: [
				['tariff' => 'H', 'amount' => 100.0, 'accountNumber' => '4000'],
				['tariff' => 'H', 'amount' => 50.0, 'accountNumber' => '4000'],
				['tariff' => 'RC', 'amount' => 200.0, 'accountNumber' => '4100'],
			],
			label: 'Purchase invoice 1'
		);

		self::assertCount(3, $result['lines']);
		self::assertSame(['H'], array_keys($result['groups']));
		self::assertSame(15000, $result['groups']['H']['base']);
		self::assertEqualsWithDelta(3150.0, $result['groups']['H']['vat'], 0.001);
		self::assertSame(['RC'], array_keys($result['reverse']));
		self::assertEqualsWithDelta(4200.0, $result['reverse']['RC'], 0.001);
		self::assertSame(0, $result['privateVat']);
	}//end testGroupsPerTariffAndCollectsReverseCharge()

	/**
	 * The VAT on private shares is summed so the caller can subtract it from the invoice VAT.
	 *
	 * @return void
	 */
	public function testPrivateVatIsSummed(): void {
		$result = $this->rows(splitOverride: ['lines' => [], 'base' => 0, 'vat' => null, 'privateVat' => 70])->collect(
			invoiceLines: [['tariff' => 'H', 'amount' => 1.0], ['tariff' => 'H', 'amount' => 1.0]],
			label: 'x'
		);

		self::assertSame(140, $result['privateVat']);
		self::assertNull($result['groups']['H']['vat']);
	}//end testPrivateVatIsSummed()

	/**
	 * A line that is not an object stops the posting.
	 *
	 * @return void
	 */
	public function testALineThatIsNotAnObjectIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->rows()->collect(invoiceLines: ['nope'], label: 'x');
	}//end testALineThatIsNotAnObjectIsRefused()
}//end class
