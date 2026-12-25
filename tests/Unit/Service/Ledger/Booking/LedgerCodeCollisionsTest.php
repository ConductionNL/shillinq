<?php

/**
 * Unit tests for LedgerCodeCollisions.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service\Ledger\Booking
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/ledger-booking-types/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service\Ledger\Booking;

use OCA\Shillinq\Service\Ledger\Booking\LedgerCodeCollisions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A code shared by two ledgers is a finding, not an assumption (REQ-LBT-005).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(LedgerCodeCollisions::class)]
final class LedgerCodeCollisionsTest extends TestCase {

	/**
	 * Two ledgers with code 1600 give one warning naming both.
	 *
	 * @return void
	 */
	public function testASharedCodeIsOneWarningNamingBothLedgers(): void {
		$findings = (new LedgerCodeCollisions())->findings([
			['code' => '1600', 'sourceRef' => 'src:11'],
			['code' => '1600', 'sourceRef' => 'src:12'],
			['code' => '8000', 'sourceRef' => 'src:13'],
		]);

		$this->assertCount(1, $findings);
		$this->assertSame('warning', $findings[0]['severity']);
		$this->assertSame('ledger-code-not-unique', $findings[0]['code']);
		$this->assertSame(['ledgerCode' => '1600', 'ledgers' => ['src:11', 'src:12']], $findings[0]['context']);
		$this->assertStringContainsString('2 ledgers share code 1600', $findings[0]['message']);
	}

	/**
	 * The same ledger twice, unique codes, and ledgers without identity give nothing.
	 *
	 * @return void
	 */
	public function testNoFindingWithoutTwoDistinctLedgers(): void {
		$this->assertSame([], (new LedgerCodeCollisions())->findings([
			['code' => '1600', 'sourceRef' => 'src:11'],
			['code' => '1600', 'sourceRef' => 'src:11'],
			['code' => '1100', 'id' => 'uuid-1'],
			['code' => '1100'],
			['sourceRef' => 'src:14'],
		]));
	}

	/**
	 * An id counts as identity when there is no source reference.
	 *
	 * @return void
	 */
	public function testAnIdCountsAsIdentity(): void {
		$findings = (new LedgerCodeCollisions())->findings([['code' => '1600', 'id' => 'a'], ['code' => '1600', 'id' => 'b']]);

		$this->assertSame(['a', 'b'], $findings[0]['context']['ledgers']);
	}
}
