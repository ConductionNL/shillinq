<?php

/**
 * Unit tests for RunLeaseTransitionAction.
 *
 * @category Tests
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/lease-transition-wired/specs/bookkeeping-ifrs-rj-dual-gaap/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Kernel\Contracts\RegisterLocationInterface;
use OCA\Shillinq\Lifecycle\Action\RunLeaseTransitionAction;
use OCA\Shillinq\Service\LeaseAmortizationCalculator;
use OCA\Shillinq\Service\LeaseRecognitionService;
use OCA\Shillinq\Service\LeaseTransitionWizard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A lease transition record runs both IFRS 16 transition methods over the administration's active leases.
 */
#[CoversClass(RunLeaseTransitionAction::class)]
#[UsesClass(LeaseTransitionWizard::class)]
#[UsesClass(LeaseRecognitionService::class)]
#[UsesClass(LeaseAmortizationCalculator::class)]
final class RunLeaseTransitionActionTest extends TestCase {

	/**
	 * An active vehicle lease of administration adm-1.
	 *
	 * @param array<string,mixed> $overrides Fields to change.
	 *
	 * @return array<string,mixed>
	 */
	private static function lease(array $overrides = []): array {
		return array_merge(
			[
				'leaseNumber' => 'VH-T-001',
				'administrationId' => 'adm-1',
				'status' => 'active',
				'assetClass' => 'vehicle',
				'classification' => 'IFRS16-capitalised',
				'nonCancellableTermMonths' => 36,
				'paymentFrequency' => 'monthly',
				'paymentTiming' => 'in-arrears',
				'basePaymentAmount' => 1000.0,
				'paymentCurrency' => 'EUR',
				'ibrPercent' => 4.0,
				'initialDirectCosts' => 1500.0,
				'restorationObligation' => ['estimatedCost' => 2000.0, 'discountRate' => 4.0],
			],
			$overrides
		);
	}//end lease()

	/**
	 * The action over a store holding the given lease rows.
	 *
	 * @param list<array<string,mixed>> $rows    The rows findAll answers.
	 * @param array<string,mixed>|null  $filters The filters the read must use, or null not to check.
	 *
	 * @return RunLeaseTransitionAction
	 */
	private function action(array $rows, ?array $filters = null): RunLeaseTransitionAction {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('setRegister')->with('shillinq')->willReturnSelf();
		$objects->method('setSchema')->with('LeaseContract')->willReturnSelf();
		$find = $objects->method('findAll')->willReturn($rows);
		if ($filters !== null) {
			$find->with(['filters' => $filters]);
		}

		$location = $this->createMock(RegisterLocationInterface::class);
		$location->method('getRegisterSlug')->willReturn('shillinq');

		$calculator = new LeaseAmortizationCalculator();
		$wizard     = new LeaseTransitionWizard(recognitionService: new LeaseRecognitionService(calculator: $calculator), calculator: $calculator);

		return new RunLeaseTransitionAction(objectService: $objects, location: $location, wizard: $wizard);
	}//end action()

	/**
	 * A transition record as the `run` transition hands it over.
	 *
	 * @param array<string,mixed> $record The record.
	 *
	 * @return LifecycleActionContext
	 */
	private static function context(array $record): LifecycleActionContext {
		return new LifecycleActionContext(objectData: $record, previousData: $record, parameters: [], actionName: 'run');
	}//end context()

	/**
	 * Modified retrospective: the right-of-use asset equals the liability and retained earnings stay untouched.
	 *
	 * @return void
	 */
	public function testModifiedRetrospectiveSetsTheAssetEqualToTheLiability(): void {
		$record = ['administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective', 'status' => 'draft'];

		$out = $this->action(rows: [self::lease()], filters: ['administrationId' => 'adm-1', 'status' => 'active'])
			->execute(self::context($record));

		self::assertSame('modified-retrospective', $out['method']);
		self::assertSame(1, $out['leaseCount']);
		self::assertGreaterThan(0.0, $out['totalLeaseLiability']);
		self::assertSame(0.0, $out['openingRetainedEarningsAdjustment']);
		self::assertSame('adm-1', $out['administrationId'], 'the record keeps its own fields');
		self::assertSame('2026-01-01', $out['transitionDate']);
	}//end testModifiedRetrospectiveSetsTheAssetEqualToTheLiability()

	/**
	 * Full retrospective: the catch-up between asset and liability goes to opening retained earnings.
	 *
	 * @return void
	 */
	public function testFullRetrospectivePostsTheCatchUpToRetainedEarnings(): void {
		$record = ['administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'full-retrospective'];

		$out = $this->action(rows: [self::lease()])->execute(self::context($record));

		self::assertSame('full-retrospective', $out['method']);
		$catchUp = round($out['totalRouAsset'] - $out['totalLeaseLiability'], 2);
		self::assertNotSame(0.0, $catchUp);
		self::assertEqualsWithDelta(-$catchUp, $out['openingRetainedEarningsAdjustment'], 0.01);
	}//end testFullRetrospectivePostsTheCatchUpToRetainedEarnings()

	/**
	 * Only the administration's active leases count, also when the store answers more.
	 *
	 * @return void
	 */
	public function testOnlyTheAdministrationsActiveLeasesCount(): void {
		$rows = [
			self::lease(),
			self::lease(['leaseNumber' => 'OTHER', 'administrationId' => 'adm-2']),
			self::lease(['leaseNumber' => 'DRAFT', 'status' => 'draft']),
		];

		$out = $this->action(rows: $rows)->execute(
			self::context(['administrationId' => 'adm-1', 'transitionDate' => '2026-01-01', 'method' => 'modified-retrospective'])
		);

		self::assertSame(1, $out['leaseCount']);
		self::assertSame('VH-T-001', $out['recognitions'][0]['leaseNumber']);
	}//end testOnlyTheAdministrationsActiveLeasesCount()

	/**
	 * A chosen practical expedient reaches the calculation: short-term exempt leases stay out.
	 *
	 * @return void
	 */
	public function testThePracticalExpedientsReachTheCalculation(): void {
		$rows   = [self::lease(), self::lease(['leaseNumber' => 'COPIER', 'classification' => 'short-term-exempt'])];
		$record = [
			'administrationId' => 'adm-1',
			'transitionDate' => '2026-01-01',
			'method' => 'modified-retrospective',
			'practicalExpedients' => ['short-term-exempt-at-transition' => true],
		];

		$out = $this->action(rows: $rows)->execute(self::context($record));

		self::assertSame(1, $out['leaseCount']);
		self::assertTrue($out['practicalExpedients']['short-term-exempt-at-transition']);
	}//end testThePracticalExpedientsReachTheCalculation()

	/**
	 * A record without a transition date is refused before anything is read.
	 *
	 * @return void
	 */
	public function testARecordWithoutATransitionDateIsRefused(): void {
		$this->expectException(RuntimeException::class);

		$this->action(rows: [])->execute(self::context(['administrationId' => 'adm-1', 'method' => 'full-retrospective']));
	}//end testARecordWithoutATransitionDateIsRefused()
}//end class
