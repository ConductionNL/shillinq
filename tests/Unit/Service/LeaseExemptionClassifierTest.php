<?php

/**
 * LeaseExemptionClassifierTest — a lease's classification follows the exemption policy in effect.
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

use OCA\Shillinq\Service\LeaseExemptionClassifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers OCA\Shillinq\Service\LeaseExemptionClassifier.
 */
#[CoversClass(LeaseExemptionClassifier::class)]
final class LeaseExemptionClassifierTest extends TestCase {

	/**
	 * The classifier under test.
	 *
	 * @var LeaseExemptionClassifier
	 */
	private LeaseExemptionClassifier $classifier;

	/**
	 * Set up the classifier.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->classifier = new LeaseExemptionClassifier();
	}//end setUp()

	/**
	 * A policy that elects the short-term exemption for vehicles and the low-value exemption for IT hardware.
	 *
	 * @param string $id        The policy id.
	 * @param string $effective The effective date.
	 * @param float  $threshold The low-value threshold.
	 *
	 * @return array<string,mixed>
	 */
	private static function policy(string $id='lpe-1', string $effective='2024-01-01', float $threshold=5000.0): array {
		return [
			'id'                  => $id,
			'policyEffectiveDate' => $effective,
			'shortTermByClass'    => ['vehicle' => true, 'real-estate' => false, 'IT-hardware' => true],
			'lowValueThreshold'   => $threshold,
			'lowValueByClass'     => ['vehicle' => false, 'IT-hardware' => true],
		];
	}//end policy()

	/**
	 * A lease with the given overrides.
	 *
	 * @param array<string,mixed> $fields Fields that replace the defaults.
	 *
	 * @return array<string,mixed>
	 */
	private static function lease(array $fields=[]): array {
		return array_merge(
			[
				'assetClass'               => 'vehicle',
				'commencementDate'         => '2024-03-01',
				'nonCancellableTermMonths' => 12,
				'classification'           => 'IFRS16-capitalised',
			],
			$fields
		);
	}//end lease()

	/**
	 * The classification a lease gets under the given policies.
	 *
	 * @param array<string,mixed>            $lease    The lease.
	 * @param array<int,array<string,mixed>> $policies The policies.
	 *
	 * @return string
	 */
	private function classOf(array $lease, array $policies): string {
		return $this->classifier->classify(lease: $lease, policies: $policies)['classification'];
	}//end classOf()

	/**
	 * Scenario: a 12-month vehicle lease under a policy that elects the short-term exemption is short-term-exempt.
	 *
	 * @return void
	 */
	public function testTwelveMonthVehicleLeaseIsShortTermExempt(): void {
		$result = $this->classifier->classify(lease: self::lease(), policies: [self::policy()]);

		self::assertSame(expected: 'short-term-exempt', actual: $result['classification']);
		self::assertSame(expected: 'lpe-1', actual: $result['exemptionPolicy']);
		self::assertFalse(condition: $result['overridden']);
		self::assertStringContainsString(needle: 'IFRS 16.5', haystack: $result['classificationRationale']);
		self::assertStringContainsString(needle: 'lpe-1', haystack: $result['classificationRationale']);
	}//end testTwelveMonthVehicleLeaseIsShortTermExempt()

	/**
	 * A term over 12 months, a purchase option or a class without the election is not short-term.
	 *
	 * @return void
	 */
	public function testShortTermNeedsTheTermTheElectionAndNoPurchaseOption(): void {
		$policies = [self::policy()];

		$class = $this->classOf(lease: self::lease(fields: ['nonCancellableTermMonths' => 13]), policies: $policies);
		self::assertSame(expected: 'IFRS16-capitalised', actual: $class);
		$class = $this->classOf(lease: self::lease(fields: ['purchaseOption' => true]), policies: $policies);
		self::assertSame(expected: 'IFRS16-capitalised', actual: $class);
		$class = $this->classOf(lease: self::lease(fields: ['assetClass' => 'real-estate']), policies: $policies);
		self::assertSame(expected: 'IFRS16-capitalised', actual: $class);
	}//end testShortTermNeedsTheTermTheElectionAndNoPurchaseOption()

	/**
	 * Scenario: an asset worth less than the threshold, in a class that elects it, is low-value-exempt.
	 *
	 * @return void
	 */
	public function testAssetBelowTheThresholdIsLowValueExempt(): void {
		$lease  = self::lease(fields: ['assetClass' => 'IT-hardware', 'nonCancellableTermMonths' => 36, 'assetFairValueWhenNew' => 2000]);
		$result = $this->classifier->classify(lease: $lease, policies: [self::policy()]);

		self::assertSame(expected: 'low-value-exempt', actual: $result['classification']);
		self::assertStringContainsString(needle: '2000.00', haystack: $result['classificationRationale']);
		self::assertStringContainsString(needle: '5000.00', haystack: $result['classificationRationale']);
	}//end testAssetBelowTheThresholdIsLowValueExempt()

	/**
	 * The threshold itself still qualifies; a cent above it, an unknown value or a term over 5 years does not.
	 *
	 * @return void
	 */
	public function testLowValueComparesTheValueWithTheThreshold(): void {
		$policies = [self::policy()];
		$base     = ['assetClass' => 'IT-hardware', 'nonCancellableTermMonths' => 36];
		$long     = ['assetClass' => 'IT-hardware', 'nonCancellableTermMonths' => 61, 'assetFairValueWhenNew' => 100];

		$class = $this->classOf(lease: self::lease(fields: $base + ['assetFairValueWhenNew' => 5000]), policies: $policies);
		self::assertSame(expected: 'low-value-exempt', actual: $class);
		$class = $this->classOf(lease: self::lease(fields: $base + ['assetFairValueWhenNew' => 5000.01]), policies: $policies);
		self::assertSame(expected: 'IFRS16-capitalised', actual: $class);
		self::assertSame(expected: 'IFRS16-capitalised', actual: $this->classOf(lease: self::lease(fields: $base), policies: $policies));
		self::assertSame(expected: 'IFRS16-capitalised', actual: $this->classOf(lease: self::lease(fields: $long), policies: $policies));
	}//end testLowValueComparesTheValueWithTheThreshold()

	/**
	 * A lease marked as an override with a rationale keeps its own classification; without a rationale it does not.
	 *
	 * @return void
	 */
	public function testOverrideWithRationaleKeepsTheOperatorsClassification(): void {
		$reason   = 'Fleet car, will be renewed every year.';
		$override = self::lease(fields: ['classificationOverride' => true, 'classificationRationale' => $reason]);
		$result   = $this->classifier->classify(lease: $override, policies: [self::policy()]);

		self::assertSame(expected: 'IFRS16-capitalised', actual: $result['classification']);
		self::assertTrue(condition: $result['overridden']);
		self::assertSame(expected: $reason, actual: $result['classificationRationale']);
		self::assertSame(expected: 'lpe-1', actual: $result['exemptionPolicy']);

		$noReason = self::lease(fields: ['classificationOverride' => true, 'classificationRationale' => '  ']);
		self::assertSame(expected: 'short-term-exempt', actual: $this->classOf(lease: $noReason, policies: [self::policy()]));
	}//end testOverrideWithRationaleKeepsTheOperatorsClassification()

	/**
	 * Scenario: after a threshold raise, earlier leases keep the old threshold and later ones use the new.
	 *
	 * @return void
	 */
	public function testSupersedingPolicyAppliesFromItsEffectiveDateOnly(): void {
		$policies = [
			self::policy(id: 'lpe-new', effective: '2024-07-01', threshold: 7000.0),
			self::policy(id: 'lpe-old', effective: '2024-01-01', threshold: 5000.0),
		];
		$fields   = ['assetClass' => 'IT-hardware', 'nonCancellableTermMonths' => 36, 'assetFairValueWhenNew' => 6000];

		$before = $this->classifier->classify(lease: self::lease(fields: $fields + ['commencementDate' => '2024-06-30']), policies: $policies);
		$after  = $this->classifier->classify(lease: self::lease(fields: $fields + ['commencementDate' => '2024-07-01']), policies: $policies);

		self::assertSame(expected: 'IFRS16-capitalised', actual: $before['classification']);
		self::assertSame(expected: 'lpe-old', actual: $before['exemptionPolicy']);
		self::assertSame(expected: 'low-value-exempt', actual: $after['classification']);
		self::assertSame(expected: 'lpe-new', actual: $after['exemptionPolicy']);
	}//end testSupersedingPolicyAppliesFromItsEffectiveDateOnly()

	/**
	 * Without a policy in effect at commencement the lease is capitalised.
	 *
	 * @return void
	 */
	public function testNoPolicyInEffectCapitalises(): void {
		$result = $this->classifier->classify(lease: self::lease(fields: ['commencementDate' => '2023-12-31']), policies: [self::policy()]);

		self::assertSame(expected: 'IFRS16-capitalised', actual: $result['classification']);
		self::assertNull(actual: $result['exemptionPolicy']);
		self::assertNull(actual: $this->classifier->policyInEffect(policies: [self::policy()], date: ''));
	}//end testNoPolicyInEffectCapitalises()

	/**
	 * Elections written as yes/no and the spec's plural class name are read too; the policy id falls back to @self.
	 *
	 * @return void
	 */
	public function testReadsYesNoElectionsPluralClassesAndSelfIds(): void {
		$policy = [
			'@self'               => ['id' => 'uuid-9'],
			'policyEffectiveDate' => '2024-01-01',
			'shortTermByClass'    => ['vehicles' => 'yes'],
			'lowValueThreshold'   => 5000,
		];

		$result = $this->classifier->classify(lease: self::lease(), policies: [$policy]);

		self::assertSame(expected: 'short-term-exempt', actual: $result['classification']);
		self::assertSame(expected: 'uuid-9', actual: $result['exemptionPolicy']);

		$policy['shortTermByClass'] = ['vehicles' => 'no'];
		self::assertSame(expected: 'IFRS16-capitalised', actual: $this->classOf(lease: self::lease(), policies: [$policy]));
	}//end testReadsYesNoElectionsPluralClassesAndSelfIds()

	/**
	 * Scenario: a threshold raise supersedes the policy that was in effect before it, not a later or the same one.
	 *
	 * @return void
	 */
	public function testANewPolicySupersedesTheOneBeforeIt(): void {
		$first  = self::policy(id: 'lpe-2023', effective: '2023-01-01', threshold: 4000.0);
		$old    = self::policy(id: 'lpe-old', effective: '2024-01-01', threshold: 5000.0);
		$new    = self::policy(id: 'lpe-new', effective: '2024-07-01', threshold: 7000.0);
		$future = self::policy(id: 'lpe-2025', effective: '2025-01-01', threshold: 8000.0);

		$superseded = $this->classifier->supersededPolicy(policies: [$first, $new, $future, $old], newPolicy: $new);

		self::assertSame(expected: 'lpe-old', actual: $superseded['id']);
		self::assertNull(actual: $this->classifier->supersededPolicy(policies: [$first, $new], newPolicy: $first));
	}//end testANewPolicySupersedesTheOneBeforeIt()
}//end class
