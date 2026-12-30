<?php

/**
 * LeaseThresholdReconciliationTest — the disclosure note names each low-value threshold and its date.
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

use OCA\Shillinq\Service\LeaseThresholdReconciliation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\LeaseThresholdReconciliation.
 */
#[CoversClass(LeaseThresholdReconciliation::class)]
final class LeaseThresholdReconciliationTest extends TestCase {

	/**
	 * Scenario: raising the threshold from 5,000 to 7,000 on 2024-07-01 gives a reconciliation note.
	 *
	 * @return void
	 */
	public function testARaisedThresholdGivesTheReconciliationNote(): void {
		$policies = [
			['policyEffectiveDate' => '2024-07-01', 'lowValueThreshold' => 7000],
			['policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000],
		];

		$note = (new LeaseThresholdReconciliation())->note(policies: $policies);

		self::assertSame(
			expected: 'Low-value threshold reconciliation: 5,000 from 2024-01-01, then 7,000 from 2024-07-01. '
				.'Leases that began before a change keep the threshold in force at their commencement.',
			actual: $note
		);
	}//end testARaisedThresholdGivesTheReconciliationNote()

	/**
	 * A threshold that never changed needs no note.
	 *
	 * @return void
	 */
	public function testAnUnchangedThresholdGivesNoNote(): void {
		$none   = (new LeaseThresholdReconciliation())->note(policies: []);
		$single = (new LeaseThresholdReconciliation())->note(policies: [['policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000]]);
		$same   = (new LeaseThresholdReconciliation())->note(
			policies: [
				['policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000],
				['policyEffectiveDate' => '2025-01-01', 'lowValueThreshold' => 5000.0],
			]
		);

		self::assertSame(expected: ['', '', ''], actual: [$none, $single, $same]);
	}//end testAnUnchangedThresholdGivesNoNote()

	/**
	 * A policy without a date or a threshold is ignored.
	 *
	 * @return void
	 */
	public function testPoliciesWithoutADateOrAThresholdAreIgnored(): void {
		$note = (new LeaseThresholdReconciliation())->note(
			policies: [
				['lowValueThreshold' => 5000],
				['policyEffectiveDate' => '2024-01-01'],
				['policyEffectiveDate' => '2024-02-01', 'lowValueThreshold' => 4000],
			]
		);

		self::assertSame(expected: '', actual: $note);
	}//end testPoliciesWithoutADateOrAThresholdAreIgnored()

	/**
	 * Stored rows may be objects or arrays; anything else is skipped.
	 *
	 * @return void
	 */
	public function testStoredRowsOfEitherShapeGiveTheNote(): void {
		$object = new class () implements \JsonSerializable {

			/**
			 * The row as an array.
			 *
			 * @return array<string,mixed>
			 */
			public function jsonSerialize(): array {
				return ['policyEffectiveDate' => '2024-07-01', 'lowValueThreshold' => 7000];
			}
		};

		$note = (new LeaseThresholdReconciliation())->noteFrom(
			rows: [$object, ['policyEffectiveDate' => '2024-01-01', 'lowValueThreshold' => 5000], 'not a row']
		);

		self::assertStringContainsString(needle: '5,000 from 2024-01-01, then 7,000 from 2024-07-01', haystack: $note);
	}//end testStoredRowsOfEitherShapeGiveTheNote()
}//end class
