<?php

/**
 * Unit tests for PayoutBankMatcher::find.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Payout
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

namespace OCA\Shillinq\Tests\Unit\Service\Payout;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Shillinq\Kernel\Contracts\ManualMatchServiceInterface;
use OCA\Shillinq\Service\Payout\PayoutBankMatcher;
use OCA\Shillinq\Service\Payout\PayoutIntakeService;
use OCA\Shillinq\Service\RegisterLocation;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which booked payout a bank line brought in.
 */
#[CoversClass(\OCA\Shillinq\Service\Payout\PayoutBankMatcher::class)]
#[UsesClass(\OCA\Shillinq\Util\ObjectIdentifier::class)]
#[UsesClass(\OCA\Shillinq\Support\Cents::class)]
final class PayoutBankMatcherTest extends TestCase {

	/**
	 * The matcher over the given payouts.
	 *
	 * @param ObjectServiceInterface $store The store.
	 *
	 * @return PayoutBankMatcher
	 */
	private function matcher(ObjectServiceInterface $store): PayoutBankMatcher {
		return new PayoutBankMatcher(
			objectService: $store,
			registerLocation: $this->createConfiguredMock(RegisterLocation::class, ['getRegisterSlug' => 'shillinq']),
			manualMatch: $this->createMock(ManualMatchServiceInterface::class)
		);
	}//end matcher()

	/**
	 * A line without a positive amount or without any text is not read against the payouts.
	 *
	 * @return void
	 */
	public function testALineWithoutAmountOrTextMatchesNothingAndReadsNothing(): void {
		$store = $this->createMock(ObjectServiceInterface::class);
		$store->expects($this->never())->method('findAll');
		$matcher = $this->matcher($store);

		self::assertNull($matcher->find(['amount' => 0, 'remittanceInfo' => 'STL-1']));
		self::assertNull($matcher->find(['amount' => -12.5, 'remittanceInfo' => 'STL-1']));
		self::assertNull($matcher->find(['amount' => 12.5, 'remittanceInfo' => '  ']));
	}//end testALineWithoutAmountOrTextMatchesNothingAndReadsNothing()

	/**
	 * A payout without a settlement reference is never quoted by a line, so only the referenced one matches.
	 *
	 * @return void
	 */
	public function testAPayoutWithoutAReferenceIsNeverMatched(): void {
		$store = new InMemoryObjectServiceStub(
			[
				PayoutIntakeService::SCHEMA => [
					['id' => 'po-blank', 'state' => 'booked', 'amountNet' => 99.5, 'settlementReference' => ''],
					['id' => 'po-ref', 'state' => 'booked', 'amountNet' => 99.5, 'settlementReference' => 'STL-7'],
				],
			]
		);

		$found = $this->matcher($store)->find(['amount' => 99.5, 'remittanceInfo' => 'Uitbetaling STL-7 november']);

		self::assertSame('po-ref', $found['id'] ?? null);
	}//end testAPayoutWithoutAReferenceIsNeverMatched()
}//end class
