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
use OCA\Shillinq\Lifecycle\PurchaseOrderAcknowledgementGuard;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * The guard and the action of the acknowledge transition.
 *
 * @spec openspec/changes/portal-supplier-po-acknowledgement/specs/portal-supplier-po-acknowledgement/spec.md
 */
final class PurchaseOrderAcknowledgementLifecycleTest extends TestCase {

	public function testTheGuardAllowsAnIssuedOrderOnce(): void {
		$guard = new PurchaseOrderAcknowledgementGuard();

		$this->assertTrue($guard->check(object: ['statusCode' => 'sent'], action: 'acknowledge', userId: '')->isAllowed());
		$this->assertTrue($guard->check(object: ['statusCode' => 'sent', 'acknowledgedAt' => ' '], action: 'acknowledge', userId: '')->isAllowed());
	}//end testTheGuardAllowsAnIssuedOrderOnce()

	public function testTheGuardRefusesAnAcknowledgedOrderAndOneThatIsNotIssued(): void {
		$guard = new PurchaseOrderAcknowledgementGuard();

		$done = $guard->check(object: ['statusCode' => 'sent', 'acknowledgedAt' => '2026-12-01T10:00:00+00:00'], action: 'acknowledge', userId: '');
		$this->assertFalse($done->isAllowed());
		$this->assertSame(PurchaseOrderAcknowledgementGuard::REFUSAL_ALREADY, $done->getMessage());

		$draft = $guard->check(object: ['statusCode' => 'approved'], action: 'acknowledge', userId: '');
		$this->assertFalse($draft->isAllowed());
		$this->assertSame(PurchaseOrderAcknowledgementGuard::REFUSAL_NOT_ISSUED, $draft->getMessage());
	}//end testTheGuardRefusesAnAcknowledgedOrderAndOneThatIsNotIssued()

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
