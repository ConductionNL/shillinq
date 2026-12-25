<?php

/**
 * Unit tests for LedgerActuals::postedBetween: the administration's posted
 * transactions dated inside a period, with the end day inclusive or not.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/budget-projection-engine/spec.md#req-bpe-009
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\LedgerActuals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LedgerActuals::class)]
class LedgerActualsPostedBetweenTest extends TestCase {

	/**
	 * A GL transaction.
	 *
	 * @param string $id             The id.
	 * @param string $postingDate    The posting date.
	 * @param string $administration The administration.
	 * @param string $state          The state.
	 *
	 * @return array<string,string>
	 */
	private function transaction(string $id, string $postingDate, string $administration='adm-1', string $state='posted'): array {
		return ['id' => $id, 'postingDate' => $postingDate, 'administrationId' => $administration, 'state' => $state];
	}//end transaction()

	/**
	 * The ids a scope lets through.
	 *
	 * @param bool $inclusive Whether the end day counts.
	 *
	 * @return list<string>
	 */
	private function ids(bool $inclusive): array {
		$transactions = [
			$this->transaction('first-day', '2026-01-01'),
			$this->transaction('last-day', '2026-12-31'),
			$this->transaction('before', '2025-12-31'),
			$this->transaction('after', '2027-01-01'),
			$this->transaction('other-admin', '2026-06-01', 'adm-2'),
			$this->transaction('draft', '2026-06-01', 'adm-1', 'draft'),
			$this->transaction('undated', ''),
		];
		$scope        = ['administrationId' => 'adm-1', 'from' => '2026-01-01', 'to' => '2026-12-31', 'inclusive' => $inclusive];
		return array_column((new LedgerActuals())->postedBetween(transactions: $transactions, scope: $scope), 'id');
	}//end ids()

	/**
	 * An inclusive end day counts, the first day always does.
	 *
	 * @return void
	 */
	public function testAnInclusiveEndDayCounts(): void {
		self::assertSame(['first-day', 'last-day'], $this->ids(inclusive: true));
	}//end testAnInclusiveEndDayCounts()

	/**
	 * An exclusive end day does not count; other administrations, unposted and undated transactions never do.
	 *
	 * @return void
	 */
	public function testAnExclusiveEndDayDoesNotCount(): void {
		self::assertSame(['first-day'], $this->ids(inclusive: false));
	}//end testAnExclusiveEndDayDoesNotCount()
}//end class
