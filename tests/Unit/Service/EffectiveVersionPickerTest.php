<?php

/**
 * Effective Version Picker Test
 *
 * Unit tests for the latest-effective version selection.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://shillinq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\EffectiveVersionPicker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The version in effect on a date is the one with the highest effective date that has started and not ended.
 *
 * @spec openspec/specs/security-endpoint-guards/spec.md#req-001
 */
#[CoversClass(EffectiveVersionPicker::class)]
class EffectiveVersionPickerTest extends TestCase {

	/**
	 * The picker over the `expiresAt` end field.
	 *
	 * @return EffectiveVersionPicker
	 */
	private function picker(): EffectiveVersionPicker {
		return new EffectiveVersionPicker(endField: 'expiresAt');
	}//end picker()

	/**
	 * The highest effective date that has started wins over earlier versions.
	 *
	 * @return void
	 */
	public function testHighestStartedVersionWins(): void {
		$records = [
			['id' => 'v1', 'effectiveDate' => '2025-01-01'],
			['id' => 'v3', 'effectiveDate' => '2026-06-01'],
			['id' => 'v2', 'effectiveDate' => '2026-01-01'],
		];

		self::assertSame(expected: 'v3', actual: $this->picker()->pick(records: $records, date: '2026-12-30')['id']);
		self::assertSame(expected: 'v2', actual: $this->picker()->pick(records: $records, date: '2026-03-01')['id']);
	}//end testHighestStartedVersionWins()

	/**
	 * A version that starts after the date is skipped, and its first day counts.
	 *
	 * @return void
	 */
	public function testFutureVersionIsSkippedAndItsFirstDayCounts(): void {
		$records = [['id' => 'now', 'effectiveDate' => '2026-01-01'], ['id' => 'next', 'effectiveDate' => '2027-01-01']];

		self::assertSame(expected: 'now', actual: $this->picker()->pick(records: $records, date: '2026-12-31')['id']);
		self::assertSame(expected: 'next', actual: $this->picker()->pick(records: $records, date: '2027-01-01')['id']);
		self::assertNull(actual: $this->picker()->pick(records: $records, date: '2025-12-31'));
	}//end testFutureVersionIsSkippedAndItsFirstDayCounts()

	/**
	 * A version whose end is before the date is skipped; its last day still counts.
	 *
	 * @return void
	 */
	public function testEndedVersionIsSkippedAndItsLastDayCounts(): void {
		$records = [['id' => 'old', 'effectiveDate' => '2025-01-01', 'expiresAt' => '2026-06-30']];

		self::assertSame(expected: 'old', actual: $this->picker()->pick(records: $records, date: '2026-06-30')['id']);
		self::assertNull(actual: $this->picker()->pick(records: $records, date: '2026-07-01'));
	}//end testEndedVersionIsSkippedAndItsLastDayCounts()

	/**
	 * Only the configured end field closes a version.
	 *
	 * @return void
	 */
	public function testOnlyTheConfiguredEndFieldClosesAVersion(): void {
		$records = [['id' => 'v', 'effectiveDate' => '2025-01-01', 'expiresAt' => '2026-01-01', 'endDate' => '2030-01-01']];

		self::assertNull(actual: $this->picker()->pick(records: $records, date: '2026-06-01'));
		self::assertSame(expected: 'v', actual: (new EffectiveVersionPicker(endField: 'endDate'))->pick(records: $records, date: '2026-06-01')['id']);
	}//end testOnlyTheConfiguredEndFieldClosesAVersion()

	/**
	 * A version without a start or an end is always in effect, and a tie keeps the first seen.
	 *
	 * @return void
	 */
	public function testOpenVersionsApplyAndATieKeepsTheFirst(): void {
		$records = [['id' => 'first'], ['id' => 'second']];

		self::assertSame(expected: 'first', actual: $this->picker()->pick(records: $records, date: '2026-12-30')['id']);
		self::assertNull(actual: $this->picker()->pick(records: [], date: '2026-12-30'));
	}//end testOpenVersionsApplyAndATieKeepsTheFirst()
}//end class
