<?php

/**
 * SwingPairsVatSideAndLineRateTest — the soft close account pairs, the VAT correction side totals and the VAT rate of an invoice line.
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
 *
 * @spec openspec/specs/bookkeeping-vat-btw-filing/spec.md
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\SoftCloseSwingCheck;
use OCA\Shillinq\Service\Tax\VatTariffRefusedException;
use OCA\Shillinq\Service\VATCalculationService;
use OCA\Shillinq\Service\VatCorrectionPostingRun;
use PHPUnit\Framework\TestCase;

/**
 * Covers SoftCloseSwingCheck::accountPairs, VatCorrectionPostingRun::addToSide and VATCalculationService::lineRate.
 */
final class SwingPairsVatSideAndLineRateTest extends TestCase {

	public function testAccountsAreListedByNumberWithTheirActualAndBasisCents(): void {
		$pairs = SoftCloseSwingCheck::accountPairs(['8000' => 12000, '4100' => 500], ['8000' => 10000, '1100' => 7]);

		$this->assertSame(['1100', '4100', '8000'], array_column($pairs, 'glAccountNumber'));
		$this->assertSame(
			['glAccountNumber' => '8000', 'accountGroupCode' => SoftCloseSwingCheck::DEFAULT_ACCOUNT_GROUP, 'actualCents' => 12000, 'basisCents' => 10000, 'attributions' => []],
			$pairs[2]
		);
		$this->assertSame([0, 7], [$pairs[0]['actualCents'], $pairs[0]['basisCents']], 'an account only in the basis has no actual');
		$this->assertSame([500, 0], [$pairs[1]['actualCents'], $pairs[1]['basisCents']], 'an account only in the actuals has no basis');
	}

	public function testAnAccountWithNothingOnEitherSideIsLeftOut(): void {
		$pairs = SoftCloseSwingCheck::accountPairs(['8000' => 0, '4100' => 5], ['8000' => 0]);

		$this->assertSame(['4100'], array_column($pairs, 'glAccountNumber'));
		$this->assertSame([], SoftCloseSwingCheck::accountPairs([], []));
	}

	public function testADeltaLineIsAddedToTheTotalOfItsSide(): void {
		$run = new VatCorrectionPostingRun('adm-1', 'vc-1');

		$run->addToSide('debit', 1000);
		$run->addToSide('credit', 400);
		$run->addToSide('debit', 250);

		$this->assertSame(1250, $run->totalDebitCt);
		$this->assertSame(400, $run->totalCreditCt);
	}

	public function testAnythingButDebitCountsAsCredit(): void {
		$run = new VatCorrectionPostingRun('adm-1', 'vc-1');

		$run->addToSide('credit', 300);
		$run->addToSide('', 200);

		$this->assertSame(0, $run->totalDebitCt);
		$this->assertSame(500, $run->totalCreditCt);
	}

	public function testALineWithoutATariffUsesItsOwnRateOrTwentyOnePercent(): void {
		$service = new VATCalculationService();

		$this->assertSame(9.0, $service->lineRate(['vatRate' => '9']));
		$this->assertSame(21.0, $service->lineRate([]));
		$this->assertSame(21.0, $service->lineRate(['vatTariff' => '  ', 'vatRate' => null]));
	}

	public function testALineWithATariffButNoResolverOrDateIsRefused(): void {
		try {
			(new VATCalculationService())->lineRate(['vatTariff' => 'high', 'documentDate' => '2026-12-01']);
			$this->fail('A tariff cannot be resolved without a resolver.');
		} catch (VatTariffRefusedException $refusal) {
			$this->assertSame('high', $refusal->tariffCode);
			$this->assertSame('unknown', $refusal->why);
		}
	}
}
