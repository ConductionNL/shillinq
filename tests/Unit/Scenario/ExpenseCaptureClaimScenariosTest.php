<?php

/**
 * Scenario tests for the receipt photo and expense claim scenarios of the expense capture spec.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Scenario
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expense-capture-core/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Scenario;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Proves what the Receipt and ExpenseClaimEntry schemas refuse and what they leave to nobody.
 */
final class ExpenseCaptureClaimScenariosTest extends TestCase {

	/**
	 * A valid receipt.
	 *
	 * @return array<string,mixed>
	 */
	private function receipt(): array {
		return [
			'receiptNumber'        => 'REC-2026-0001',
			'photoUri'             => 's3://shillinq-receipts/2026/REC-2026-0001.jpg',
			'amount'               => 50.0,
			'currency'             => 'EUR',
			'amountInBaseCurrency' => 50.0,
			'receiptDate'          => '2026-06-01',
			'category'             => 'travel',
			'administrationId'     => '11111111-1111-4111-8111-111111111111',
		];
	}//end receipt()

	/**
	 * A claim with no receipts, mileage or per-diem.
	 *
	 * @return array<string,mixed>
	 */
	private function emptyClaim(): array {
		return [
			'claimNumber'      => 'EXP-2026-0001',
			'employeeId'       => 'employee-1',
			'fromDate'         => '2026-06-01',
			'toDate'           => '2026-06-03',
			'totalAmount'      => 0,
			'currency'         => 'EUR',
			'approvalState'    => 'pending',
			'state'            => 'draft',
			'administrationId' => '11111111-1111-4111-8111-111111111111',
		];
	}//end emptyClaim()

	/**
	 * Scenario: Photo URI is required before claim submission.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-photo-uri-is-required-before-claim-submission
	 *
	 * @return void
	 */
	public function testAReceiptWithoutAPhotoIsRefused(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Receipt', object: $this->receipt()));

		$this->assertArrayHasKey(key: '/photoUri', array: RegisterSchema::errors(slug: 'Receipt', object: ['photoUri' => null] + $this->receipt()));

		$without = $this->receipt();
		unset($without['photoUri']);
		$this->assertNotSame(expected: [], actual: RegisterSchema::errors(slug: 'Receipt', object: $without));
	}//end testAReceiptWithoutAPhotoIsRefused()

	/**
	 * Scenario: Claim auto-sums line totals.
	 *
	 * The claim declares the sum as an aggregation over its receipts, mileage and per-diem;
	 * OpenRegister runs it, so only the declaration is asserted.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-claim-auto-sums-line-totals
	 *
	 * @return void
	 */
	public function testTheClaimTotalIsDeclaredAsTheSumOfItsThreeKindsOfLine(): void {
		$aggregation = RegisterSchema::schema(slug: 'ExpenseClaimEntry')['x-openregister-aggregations']['claimTotalAmount'];

		$this->assertSame(expected: 'sum', actual: $aggregation['operation']);
		$this->assertSame(expected: 'totalAmount', actual: $aggregation['targetField']);
		$this->assertSame(
			expected: [['Receipt', 'amountInBaseCurrency'], ['MileageEntry', 'totalAmount'], ['PerDiem', 'allowanceAmount']],
			actual: array_map(static fn (array $source): array => [$source['schema'], $source['amountField']], $aggregation['sources'])
		);
	}//end testTheClaimTotalIsDeclaredAsTheSumOfItsThreeKindsOfLine()

	/**
	 * Scenario: Empty claim is rejected (drift pinned).
	 *
	 * The schema accepts a claim without any item; the rule is only in the description of the
	 * submit transition, whose guard checks the settlement mode.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-empty-claim-is-rejected
	 *
	 * @return void
	 */
	public function testTheAtLeastOneItemRuleOfASubmitIsOnlyInItsDescription(): void {
		$schema = RegisterSchema::schema(slug: 'ExpenseClaimEntry');
		$submit = $schema['x-openregister-lifecycle']['transitions']['submit'];

		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'ExpenseClaimEntry', object: $this->emptyClaim()));
		$this->assertStringContainsString(needle: 'at least one line item', haystack: $submit['description']);
		$this->assertStringContainsString(needle: 'requireSettlementModeConsistency', haystack: $submit['requires']);
		$this->assertArrayNotHasKey(key: 'preconditions', array: $submit);
	}//end testTheAtLeastOneItemRuleOfASubmitIsOnlyInItsDescription()

	/**
	 * A valid mileage entry of 150 km.
	 *
	 * @return array<string,mixed>
	 */
	private function mileage(): array {
		return [
			'mileageNumber'    => 'MIL-2026-0001',
			'journeyDate'      => '2026-06-01',
			'fromLocation'     => 'Utrecht',
			'toLocation'       => 'Amsterdam',
			'distance'         => 150,
			'vehicleType'      => 'car',
			'administrationId' => '11111111-1111-4111-8111-111111111111',
		];
	}//end mileage()

	/**
	 * Scenario: Schema rejects negative amount.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-schema-rejects-negative-amount
	 *
	 * @return void
	 */
	public function testAReceiptWithANegativeAmountIsRefused(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'Receipt', object: ['amount' => 0] + $this->receipt()));

		$this->assertArrayHasKey(key: '/amount', array: RegisterSchema::errors(slug: 'Receipt', object: ['amount' => -25.0] + $this->receipt()));
	}//end testAReceiptWithANegativeAmountIsRefused()

	/**
	 * Scenario: Zero or negative distance is rejected.
	 *
	 * @spec openspec/specs/expense-capture-core/spec.md#scenario-zero-or-negative-distance-is-rejected
	 *
	 * @return void
	 */
	public function testAJourneyWithZeroOrNegativeDistanceIsRefused(): void {
		$this->assertSame(expected: [], actual: RegisterSchema::errors(slug: 'MileageEntry', object: $this->mileage()));

		foreach ([0, -5] as $distance) {
			$errors = RegisterSchema::errors(slug: 'MileageEntry', object: ['distance' => $distance] + $this->mileage());
			$this->assertArrayHasKey(key: '/distance', array: $errors);
		}
	}//end testAJourneyWithZeroOrNegativeDistanceIsRefused()
}
