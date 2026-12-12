<?php

/**
 * Unit tests for LockPassThroughMarkupAction — the markup locked onto a claim's items at submit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle\Action
 *
 * @spec openspec/changes/archive/2026-11-25-sales-time-and-expense-billing/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle\Action;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\LockPassThroughMarkupAction;
use OCA\Shillinq\Tests\Unit\Service\Support\InMemoryObjectServiceStub;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The submitted claim's pass-through items carry the rule, the rate and the
 * amount, and a later rule change leaves them as they were.
 */
final class LockPassThroughMarkupActionTest extends TestCase {

	/** @var array<int, array{schema:string, object:array<string,mixed>}> */
	private array $saved = [];

	private function store(array $rules): InMemoryObjectServiceStub {
		return new InMemoryObjectServiceStub(
			data: [
				'Receipt' => [
					['id' => 'r-train', 'administrationId' => 'adm-1', 'settlementMode' => 'pass-through', 'linkedCustomerId' => 'anker', 'category' => 'travel', 'amountInBaseCurrency' => 42.80],
					['id' => 'r-park', 'administrationId' => 'adm-1', 'settlementMode' => 'pass-through', 'linkedCustomerId' => 'anker', 'category' => 'parking', 'amountInBaseCurrency' => 12.50],
					['id' => 'r-own', 'administrationId' => 'adm-1', 'settlementMode' => 'reimbursable', 'linkedCustomerId' => 'anker', 'category' => 'travel', 'amountInBaseCurrency' => 20.00],
				],
				'MileageEntry' => [
					['id' => 'm-1', 'administrationId' => 'adm-1', 'settlementMode' => 'pass-through', 'linkedCustomerId' => 'anker', 'totalAmount' => 23.00],
				],
				'PassThroughMarkupRule' => $rules,
			],
			saveSink: $this->saved
		);
	}

	private function action(InMemoryObjectServiceStub $store): LockPassThroughMarkupAction {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');

		return new LockPassThroughMarkupAction($store, $config, $this->createMock(LoggerInterface::class));
	}

	private function claim(): array {
		return ['id' => 'claim-1', 'administrationId' => 'adm-1', 'receiptIds' => ['r-train', 'r-park', 'r-own', ''], 'mileageIds' => ['m-1']];
	}

	private function savedItem(string $id): ?array {
		foreach ($this->saved as $write) {
			if (($write['object']['id'] ?? null) === $id) {
				return $write['object'];
			}
		}

		return null;
	}

	public function testEachPassThroughItemCarriesTheRuleRateAndAmountItGotAtSubmit(): void {
		$store = $this->store(
			[['id' => 'rule-travel', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'targetCategory' => 'travel', 'markupType' => 'percentage', 'markupValue' => 0.10]]
		);

		$claim = $this->claim();
		$this->assertSame($claim, $this->action($store)->execute(
			new LifecycleActionContext(
				objectData: $claim,
				previousData: [],
				parameters: [],
				actionName: LockPassThroughMarkupAction::NAME
			)
		));

		$train = $this->savedItem('r-train');
		$this->assertSame('rule-travel', $train['markupRuleId']);
		$this->assertSame(0.10, $train['markupRateApplied']);
		$this->assertSame(4.28, $train['markupAmountCalculated']);
		$this->assertSame(42.80, $train['amountInBaseCurrency']);

		// Mileage matches on travel, the category a mileage line resolves to.
		$mileage = $this->savedItem('m-1');
		$this->assertSame('rule-travel', $mileage['markupRuleId']);
		$this->assertSame(2.3, $mileage['markupAmountCalculated']);
	}

	public function testAPassThroughItemNoRuleAppliesToIsBilledAtCost(): void {
		$store = $this->store(
			[['id' => 'rule-travel', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'targetCategory' => 'travel', 'markupType' => 'percentage', 'markupValue' => 0.10]]
		);

		$this->action($store)->execute(
			new LifecycleActionContext(
				objectData: $this->claim(),
				previousData: [],
				parameters: [],
				actionName: LockPassThroughMarkupAction::NAME
			)
		);

		$parking = $this->savedItem('r-park');
		$this->assertNull($parking['markupRuleId']);
		$this->assertNull($parking['markupRateApplied']);
		$this->assertSame(0.0, $parking['markupAmountCalculated']);
	}

	public function testAReimbursableItemIsLeftAlone(): void {
		$this->action($this->store([]))->execute(
			new LifecycleActionContext(
				objectData: $this->claim(),
				previousData: [],
				parameters: [],
				actionName: LockPassThroughMarkupAction::NAME
			)
		);

		$this->assertNull($this->savedItem('r-own'));
		$this->assertSame(['r-train', 'r-park', 'm-1'], array_map(static fn (array $w): string => $w['object']['id'], $this->saved));
	}

	public function testALaterRuleChangeLeavesTheLockedItems(): void {
		$rules = [['id' => 'rule-travel', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'targetCategory' => 'travel', 'markupType' => 'percentage', 'markupValue' => 0.10]];
		$store = $this->store($rules);
		$this->action($store)->execute(
			new LifecycleActionContext(
				objectData: $this->claim(),
				previousData: [],
				parameters: [],
				actionName: LockPassThroughMarkupAction::NAME
			)
		);

		// The rule moves to 25 percent after submission; nothing re-runs the lock.
		$store->saveObject(object: ['id' => 'rule-travel', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'targetCategory' => 'travel', 'markupType' => 'percentage', 'markupValue' => 0.25], options: new ObjectSaveOptions(target: new ObjectFindTarget(schema: 'PassThroughMarkupRule')));

		$train = $store->setRegister('shillinq')->setSchema('Receipt')->find('r-train')->jsonSerialize();
		$this->assertSame(0.10, $train['markupRateApplied']);
		$this->assertSame(4.28, $train['markupAmountCalculated']);
	}

	public function testAFixedMarkupIsWrittenAsAnAmountWithoutARate(): void {
		$store = $this->store(
			[['id' => 'rule-flat', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'markupType' => 'fixedAmount', 'markupValue' => 5.00]]
		);

		$this->action($store)->execute(
			new LifecycleActionContext(
				objectData: $this->claim(),
				previousData: [],
				parameters: [],
				actionName: LockPassThroughMarkupAction::NAME
			)
		);

		$parking = $this->savedItem('r-park');
		$this->assertSame('rule-flat', $parking['markupRuleId']);
		$this->assertNull($parking['markupRateApplied']);
		$this->assertSame(5.0, $parking['markupAmountCalculated']);
	}

	public function testEntityRulesAreReadForTheItemsYearAndAFailedItemIsLoggedAndSkipped(): void {
		$receipt = $this->createStub(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
		$receipt->method('jsonSerialize')->willReturn(
			['id' => 'r-2026', 'administrationId' => 'adm-1', 'settlementMode' => 'pass-through', 'linkedCustomerId' => 'anker', 'category' => 'travel', 'amountInBaseCurrency' => 100.0, 'receiptDate' => '2026-03-14']
		);
		$rule = $this->createStub(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
		$rule->method('jsonSerialize')->willReturn(
			['id' => 'rule-travel', 'administrationId' => 'adm-1', 'targetCustomerId' => 'anker', 'targetCategory' => 'travel', 'markupType' => 'percentage', 'markupValue' => 0.10]
		);

		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnSelf();
		$objectService->method('find')->willReturnCallback(
			static function (int|string $id) use ($receipt) {
				if ($id === 'r-broken') {
					throw new \RuntimeException('store down');
				}

				return ($id === 'r-2026') ? $receipt : null;
			}
		);
		$filters = [];
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use ($rule, &$filters): array {
				$filters[] = $config['filters'];
				return [$rule, 'junk'];
			}
		);
		$saved = [];
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved, $receipt) {
				$saved[] = $object;
				return $receipt;
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('shillinq');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[LockPassThroughMarkup] Could not lock the markup of a claim item: store down',
			['schema' => 'Receipt', 'itemId' => 'r-broken', 'claimId' => 'claim-9']
		);

		$claim = ['id' => 'claim-9', 'administrationId' => 'adm-1', 'receiptIds' => ['r-broken', 'r-gone', 'r-2026']];
		(new LockPassThroughMarkupAction($objectService, $config, $logger))->execute(
			new LifecycleActionContext(objectData: $claim, previousData: [], parameters: [], actionName: LockPassThroughMarkupAction::NAME)
		);

		$this->assertCount(1, $saved);
		$this->assertSame('rule-travel', $saved[0]['markupRuleId']);
		$this->assertSame(10.0, $saved[0]['markupAmountCalculated']);
		$this->assertCount(1, $filters);
		$this->assertStringContainsString('2026', json_encode($filters[0]));
	}
}
