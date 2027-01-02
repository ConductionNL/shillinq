<?php

/**
 * Tests for ProfitAttributionChange: what an update of a profit attribution changes, seen from the VSO lock.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Listener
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

namespace OCA\Shillinq\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Shillinq\Listener\ProfitAttributionChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The changed fields, the signing test and the audit context of an update.
 */
#[CoversClass(ProfitAttributionChange::class)]
final class ProfitAttributionChangeTest extends TestCase {
	private const OPEN = ['administrationId' => 'adm-1', 'financialYear' => 2024, 'vso_locked' => false, 'winst' => 10];

	/**
	 * The change from the stored data to the data to save.
	 *
	 * @param array<string, mixed> $before The stored data.
	 * @param array<string, mixed> $after  The data to save.
	 *
	 * @return ProfitAttributionChange
	 */
	private static function change(array $before, array $after): ProfitAttributionChange {
		$subject = new ObjectEntity();
		$subject->setUuid('ib-1');

		return new ProfitAttributionChange($subject, $before, $after);
	}//end change()

	/**
	 * Only the fields that differ are changed, and an added or dropped field counts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testOnlyDifferingFieldsAreChanged(): void {
		self::assertSame([], self::change(self::OPEN, self::OPEN)->changedKeys());
		self::assertSame(['winst', 'note'], self::change(self::OPEN, ['winst' => 11, 'note' => 'x'] + self::OPEN)->changedKeys());
	}//end testOnlyDifferingFieldsAreChanged()

	/**
	 * A signing changes vso_locked from false to true and nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testASigningChangesOnlyTheLockFromFalseToTrue(): void {
		self::assertTrue(self::change(self::OPEN, ['vso_locked' => true] + self::OPEN)->isSigning());
		self::assertFalse(self::change(self::OPEN, ['vso_locked' => true, 'winst' => 1] + self::OPEN)->isSigning());
		self::assertFalse(self::change(['vso_locked' => true] + self::OPEN, ['vso_locked' => false] + self::OPEN)->isSigning());
	}//end testASigningChangesOnlyTheLockFromFalseToTrue()

	/**
	 * The year, the administration and the lock come from the stored data, else the new data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testTheIdentityComesFromTheStoredDataFirst(): void {
		$change = self::change(['vso_locked' => true, 'financialYear' => 2023], ['administrationId' => 'adm-9', 'financialYear' => 2030]);

		self::assertTrue($change->wasLocked());
		self::assertSame(2023, $change->year());
		self::assertSame('adm-9', $change->administrationId());
	}//end testTheIdentityComesFromTheStoredDataFirst()

	/**
	 * The audit context names the attribution, the reason and the changed fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bookkeeping-innovatiebox-administratie/spec.md#req-iba-008
	 */
	public function testTheAuditContextNamesTheRefusedChange(): void {
		self::assertSame(
			[
				'administrationId' => 'adm-1',
				'financialYear' => 2024,
				'subject_schema' => 'IBProfitAttribution',
				'subject_id' => 'ib-1',
				'reason' => 'vso_locked',
				'details' => ['changed_keys' => ['winst']],
			],
			self::change(self::OPEN, ['winst' => 11] + self::OPEN)->auditContext()
		);
	}//end testTheAuditContextNamesTheRefusedChange()
}//end class
