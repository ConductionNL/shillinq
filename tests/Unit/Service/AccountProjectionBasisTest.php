<?php

/**
 * AccountProjectionBasisTest — the projection basis keeps every constructed value.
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

use OCA\Shillinq\Service\AccountProjectionBasis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\AccountProjectionBasis.
 */
#[CoversClass(AccountProjectionBasis::class)]
final class AccountProjectionBasisTest extends TestCase {

	/**
	 * The constructed values are kept unchanged.
	 *
	 * @return void
	 */
	public function testKeepsTheConstructedValues(): void {
		$basis = new AccountProjectionBasis(
			accountNumber: '8000',
			accountType: 'revenue',
			metric: 'credit',
			actualMetricByMonth: ['2026-01' => 100.0],
			lastActualMonth: '2026-01',
			growth: ['rate' => 0.05],
			baseValue: 100,
		);

		self::assertSame(expected: '8000', actual: $basis->accountNumber);
		self::assertSame(expected: 'revenue', actual: $basis->accountType);
		self::assertSame(expected: 'credit', actual: $basis->metric);
		self::assertSame(expected: ['2026-01' => 100.0], actual: $basis->actualMetricByMonth);
		self::assertSame(expected: '2026-01', actual: $basis->lastActualMonth);
		self::assertSame(expected: ['rate' => 0.05], actual: $basis->growth);
		self::assertSame(expected: 100, actual: $basis->baseValue);
	}//end testKeepsTheConstructedValues()

	/**
	 * The optional values may be null.
	 *
	 * @return void
	 */
	public function testAllowsNullOptionalValues(): void {
		$basis = new AccountProjectionBasis(
			accountNumber: '4000',
			accountType: 'expense',
			metric: 'debit',
			actualMetricByMonth: [],
			lastActualMonth: null,
			growth: null,
			baseValue: null,
		);

		self::assertNull(actual: $basis->lastActualMonth);
		self::assertNull(actual: $basis->growth);
		self::assertNull(actual: $basis->baseValue);
	}//end testAllowsNullOptionalValues()
}//end class
