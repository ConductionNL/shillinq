<?php

/**
 * Purchase Order Acknowledgement Lifecycle Test
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\Shillinq\Lifecycle\Action\RecordAcknowledgementAction;
use OCA\Shillinq\Lifecycle\PurchaseOrderAcknowledgementRule;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The guard and the action of the acknowledge transition.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
final class PurchaseOrderAcknowledgementLifecycleTest extends TestCase {

	public function testTheRuleAllowsAnIssuedOrderOnce(): void {
		$this->assertNull((new PurchaseOrderAcknowledgementRule())->refusal(order: ['statusCode' => 'sent']));
		$this->assertNull((new PurchaseOrderAcknowledgementRule())->refusal(order: ['statusCode' => 'sent', 'acknowledgedAt' => ' ']));
	}//end testTheRuleAllowsAnIssuedOrderOnce()

	public function testTheRuleRefusesAnAcknowledgedOrderAndOneThatIsNotIssued(): void {
		$this->assertSame(
			PurchaseOrderAcknowledgementRule::REFUSAL_ALREADY,
			(new PurchaseOrderAcknowledgementRule())->refusal(order: ['statusCode' => 'sent', 'acknowledgedAt' => '2026-12-01T10:00:00+00:00'])
		);
		$this->assertSame(
			PurchaseOrderAcknowledgementRule::REFUSAL_NOT_ISSUED,
			(new PurchaseOrderAcknowledgementRule())->refusal(order: ['statusCode' => 'approved'])
		);
	}//end testTheRuleRefusesAnAcknowledgedOrderAndOneThatIsNotIssued()

	public function testTheActionRefusesAnOrderTheRuleRefuses(): void {
		$time = $this->createStub(ITimeFactory::class);
		$context = new LifecycleActionContext(
			objectData: ['statusCode' => 'sent', 'acknowledgedAt' => '2026-12-01T10:00:00+00:00', 'acknowledgedBySupplierId' => 'sup-1'],
			previousData: [],
			parameters: [],
			actionName: 'acknowledge'
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage(PurchaseOrderAcknowledgementRule::REFUSAL_ALREADY);

		(new RecordAcknowledgementAction(time: $time))->execute($context);
	}//end testTheActionRefusesAnOrderTheRuleRefuses()

	public function testTheActionStampsTheMomentAndTheSupplier(): void {
		$time = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-27T10:15:00+00:00'));

		$result = (new RecordAcknowledgementAction(time: $time))->execute(
			new LifecycleActionContext(
				objectData: ['statusCode' => 'sent', 'acknowledgedBySupplierId' => ' sup-1 '],
				previousData: [],
				parameters: [],
				actionName: 'acknowledge'
			)
		);

		$this->assertSame('2026-12-27T10:15:00+00:00', $result['acknowledgedAt']);
		$this->assertSame('sup-1', $result['acknowledgedBySupplierId']);
		$this->assertSame('sent', $result['statusCode']);
	}//end testTheActionStampsTheMomentAndTheSupplier()
}//end class
