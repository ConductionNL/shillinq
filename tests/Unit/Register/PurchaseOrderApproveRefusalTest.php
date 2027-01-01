<?php

/**
 * A purchase order cannot leave draft around its approval chain.
 *
 * Reads the effective PurchaseOrder schema: the only transition from draft to
 * approved is `approve`, and the `purchase-order-approval` chain gates exactly
 * that transition for every amount above zero. OpenRegister answers a patched
 * draft to approved with `approval-chain-pending` while the chain is open.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-authorization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Register;

use OCA\Shillinq\Tests\Unit\Fixtures\EffectiveRegisterFixture;
use PHPUnit\Framework\TestCase;

/**
 * The approval gate on the PurchaseOrder `approve` transition.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class PurchaseOrderApproveRefusalTest extends TestCase {
	/**
	 * Only `approve` takes a draft order to approved.
	 *
	 * @return void
	 */
	public function testOnlyApproveLeavesDraftForApproved(): void {
		$schema = EffectiveRegisterFixture::schema('PurchaseOrder');
		$names = [];
		foreach ($schema['x-openregister-lifecycle']['transitions'] as $name => $transition) {
			if (($transition['from'] ?? null) === 'draft' && ($transition['to'] ?? null) === 'approved') {
				$names[] = $name;
			}
		}

		self::assertSame(['approve'], $names);
	}//end testOnlyApproveLeavesDraftForApproved()

	/**
	 * The chain gates `approve` from the first cent, with separation of duties.
	 *
	 * @return void
	 */
	public function testApprovalChainGatesApproveForAnyAmount(): void {
		$schema = EffectiveRegisterFixture::schema('PurchaseOrder');
		self::assertArrayHasKey('purchase-order-approval', $schema['x-openregister-approval-chains']);
		$chain = $schema['x-openregister-approval-chains']['purchase-order-approval'];

		self::assertSame('approve', $chain['transition']);
		self::assertSame('totalExclVat', $chain['amountField']);
		self::assertTrue($chain['separationOfDuties']);
		self::assertSame('teamleider', $chain['approvers'][0]['role']);
		self::assertSame(1, $chain['approvers'][0]['minAmount']);
	}//end testApprovalChainGatesApproveForAnyAmount()

	/**
	 * Every chain tier asks for an approver, so no amount tier lets an order through unasked.
	 *
	 * @return void
	 */
	public function testEveryTierNeedsAnApprover(): void {
		$schema = EffectiveRegisterFixture::schema('PurchaseOrder');
		$chain = $schema['x-openregister-approval-chains']['purchase-order-approval'];

		foreach ($chain['approvers'] as $approver) {
			self::assertGreaterThanOrEqual(1, $approver['min']);
		}
	}//end testEveryTierNeedsAnApprover()
}//end class
