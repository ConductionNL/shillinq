<?php

/**
 * Unit tests for the ThreeWayDivergence trait.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Service\SupplierInvoiceService;
use OCA\Shillinq\Service\ThreeWayMatchingEngine;
use OCA\Shillinq\Service\ToleranceProfileService;
use OCA\Shillinq\Support\ThreeWayDivergence;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The per-field divergence of one invoice line against its PO and receipt
 * lines, and which fields fall within tolerance, as ThreeWayDivergence
 * computes them for the three-way matching engine.
 *
 * @see ThreeWayDivergence
 */
final class ThreeWayDivergenceTest extends TestCase {

	/**
	 * The tolerance service the engine asks.
	 *
	 * @var ToleranceProfileService&MockObject
	 */
	private ToleranceProfileService&MockObject $tolerance;

	/**
	 * The engine that uses the trait.
	 *
	 * @var ThreeWayMatchingEngine
	 */
	private ThreeWayMatchingEngine $engine;

	/**
	 * Build the engine with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tolerance = $this->createMock(ToleranceProfileService::class);
		$this->engine    = new ThreeWayMatchingEngine(
			$this->createMock(IAppConfig::class),
			$this->tolerance,
			$this->createMock(SupplierInvoiceService::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ObjectServiceInterface::class),
		);

	}//end setUp()

	/**
	 * The deltas, keyed by field.
	 *
	 * @param array<int, array<string, mixed>> $deltas The divergence.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byField(array $deltas): array {
		return array_column($deltas, null, 'field');

	}//end byField()

	/**
	 * Price, quantity, VAT and delivery date are compared, each signed as invoice or receipt minus expected.
	 *
	 * @return void
	 */
	public function testEveryFieldIsComparedAgainstTheOrderAndReceipt(): void {
		$deltas = self::byField(
			$this->engine->calculateDivergence(
				['unitPrice' => 1100, 'quantity' => 4, 'lineExtension' => 4400, 'vatRate' => 0.21],
				['unitPrice' => 1000, 'quantityOrdered' => 5, 'vatAmount' => 900, 'expectedDeliveryDate' => '2026-03-01'],
				['quantityAccepted' => 4, 'quantityReceived' => 5, '_receivedAt' => '2026-03-04T10:00:00Z'],
			)
		);

		self::assertSame(['unitPrice', 'quantity', 'vat', 'deliveryDate'], array_keys($deltas));
		self::assertSame(1000, $deltas['unitPrice']['expected']);
		self::assertSame(1100, $deltas['unitPrice']['actual']);
		self::assertSame(100, $deltas['unitPrice']['deltaCents']);
		self::assertSame(1000, $deltas['unitPrice']['deltaPercentage']);
		// The accepted quantity of the receipt is what the invoice is held against.
		self::assertSame(4000, $deltas['quantity']['expected']);
		self::assertSame(4000, $deltas['quantity']['actual']);
		self::assertSame(0, $deltas['quantity']['deltaPercentage']);
		self::assertSame('grn', $deltas['quantity']['source']);
		self::assertSame(924, $deltas['vat']['actual']);
		self::assertSame(24, $deltas['vat']['deltaCents']);
		self::assertSame('2026-03-04', $deltas['deliveryDate']['actual']);
		self::assertSame(3, $deltas['deliveryDate']['deltaDays']);

	}//end testEveryFieldIsComparedAgainstTheOrderAndReceipt()

	/**
	 * Without a receipt line the order's quantity counts and a missing-receipt marker is added.
	 *
	 * @return void
	 */
	public function testWithoutAReceiptTheOrderedQuantityCounts(): void {
		$deltas = self::byField(
			$this->engine->calculateDivergence(
				['unitPrice' => 900, 'quantity' => 6],
				['unitPrice' => 1000, 'quantityOrdered' => 5, 'expectedDeliveryDate' => '2026-03-01'],
				null,
			)
		);

		self::assertSame(['unitPrice', 'quantity', 'vat', 'grn_line'], array_keys($deltas));
		self::assertSame(-100, $deltas['unitPrice']['deltaCents']);
		self::assertSame(-1000, $deltas['unitPrice']['deltaPercentage']);
		self::assertSame(5000, $deltas['quantity']['expected']);
		self::assertSame(2000, $deltas['quantity']['deltaPercentage']);
		self::assertSame('po', $deltas['quantity']['source']);
		self::assertSame('missing', $deltas['grn_line']['actual']);

	}//end testWithoutAReceiptTheOrderedQuantityCounts()

	/**
	 * An invoice line without a PO line gets only the missing-order marker; a zero price base gives 0 %.
	 *
	 * @return void
	 */
	public function testMissingOrderLineAndZeroBase(): void {
		self::assertSame(
			[['field' => 'po_line', 'expected' => 'matched', 'actual' => 'missing', 'deltaCents' => null, 'deltaPercentage' => null]],
			$this->engine->calculateDivergence(['unitPrice' => 100], null, null)
		);

		$deltas = self::byField($this->engine->calculateDivergence(['unitPrice' => 100], ['unitPrice' => 0], ['quantityReceived' => 2]));
		self::assertSame(0, $deltas['unitPrice']['deltaPercentage']);
		// No accepted quantity: the received one counts.
		self::assertSame(2000, $deltas['quantity']['expected']);
		// No dates: no delivery-date delta.
		self::assertArrayNotHasKey('deliveryDate', $deltas);

	}//end testMissingOrderLineAndZeroBase()

	/**
	 * Each field goes to its own tolerance check; a presence marker is never within tolerance.
	 *
	 * @return void
	 */
	public function testEachFieldGoesToItsOwnToleranceCheck(): void {
		$profile = ['id' => 'p'];
		$this->tolerance->expects($this->exactly(2))->method('evaluateWithinTolerance')
			->with(expectedCents: 1000, actualCents: 1100, profile: $profile)
			->willReturn(true);
		$this->tolerance->expects($this->once())->method('evaluateQuantityVariance')
			->with(expectedThousandths: 5000, actualThousandths: 6000, profile: $profile)
			->willReturn(false);
		$this->tolerance->expects($this->once())->method('evaluateDateVariance')
			->with(deltaDays: 3, profile: $profile)
			->willReturn(true);

		self::assertTrue($this->engine->evaluateTolerance(['field' => 'unitPrice', 'expected' => 1000, 'actual' => 1100], $profile));
		self::assertTrue($this->engine->evaluateTolerance(['field' => 'vat', 'expected' => 1000, 'actual' => 1100], $profile));
		self::assertFalse($this->engine->evaluateTolerance(['field' => 'quantity', 'expected' => 5000, 'actual' => 6000], $profile));
		self::assertTrue($this->engine->evaluateTolerance(['field' => 'deliveryDate', 'deltaDays' => 3], $profile));
		self::assertFalse($this->engine->evaluateTolerance(['field' => 'po_line'], $profile));

	}//end testEachFieldGoesToItsOwnToleranceCheck()
}//end class
