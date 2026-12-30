<?php

/**
 * Unit tests for VatReturnChecks' per-line rate check.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Standards\Checks
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-tax-vat-return-from-books/tasks.md#task-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Standards\Checks;

use OCA\Shillinq\Standards\Checks\VatReturnChecks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A tariff without a known rate is not judged, and a transaction without a
 * number is named by its id.
 *
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(\OCA\Shillinq\Standards\Checks\VatReturnChecks::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class VatReturnChecksTest extends TestCase {

	/**
	 * Only the tariff with a known rate is checked; the offender is named by
	 * its transaction id when it has no number.
	 *
	 * @return void
	 */
	public function testAnUnknownTariffIsSkippedAndAnUnnumberedTransactionIsNamedByItsId(): void {
		$facts = [
			'rates' => ['V21' => 21],
			'transactions' => ['tx-2' => ['transactionNumber' => 'MEM-2']],
			'lines' => [
				['transactionId' => 'tx-1', 'vatTariffCode' => 'V21', 'vatAmountKind' => 'base', 'amount' => 100],
				['transactionId' => 'tx-1', 'vatTariffCode' => 'V21', 'vatAmountKind' => 'vat', 'amount' => 30],
				['transactionId' => 'tx-1', 'vatTariffCode' => 'VX', 'vatAmountKind' => 'base', 'amount' => 100],
				['transactionId' => 'tx-1', 'vatTariffCode' => 'VX', 'vatAmountKind' => 'vat', 'amount' => 99],
				['transactionId' => 'tx-2', 'vatTariffCode' => 'V21', 'vatAmountKind' => 'base', 'amount' => 100],
				['transactionId' => 'tx-2', 'vatTariffCode' => 'V21', 'vatAmountKind' => 'vat', 'amount' => 1],
			],
		];

		self::assertSame(['tx-1 (V21)', 'MEM-2 (V21)'], VatReturnChecks::offenders(VatReturnChecks::RATE_PER_LINE, $facts));

	}//end testAnUnknownTariffIsSkippedAndAnUnnumberedTransactionIsNamedByItsId()
}//end class
