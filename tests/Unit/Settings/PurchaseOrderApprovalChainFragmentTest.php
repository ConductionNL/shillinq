<?php

/**
 * Contract test for the PurchaseOrder approval chain declaration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Checks the `purchase-order-approval` block against the shape OpenRegister's
 * ApprovalChainAnnotationInstaller compiles: a real transition and amount
 * field, cumulative tiers ordered by minAmount, roles mapped to groups, and
 * separation of duties. Also checks the old in-object engine is gone from the
 * declaration: no guard on approve and no `delegated` decision.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-purchasing-approval-delegation/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The PurchaseOrder schema declares OpenRegister's approval chain.
 */
#[CoversNothing]
final class PurchaseOrderApprovalChainFragmentTest extends TestCase {

	/**
	 * The fragment declaring PurchaseOrder.
	 *
	 * @var string
	 */
	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/bookkeeping-purchase-order-3way-01-schemas-and-registers.json';

	/**
	 * The PurchaseOrder schema.
	 *
	 * @return array<string,mixed>
	 */
	private function purchaseOrder(): array {
		$fragment = json_decode((string) file_get_contents(self::FRAGMENT), true);
		self::assertIsArray($fragment, json_last_error_msg());

		return $fragment['components']['schemas']['PurchaseOrder'];
	}//end purchaseOrder()

	/**
	 * The declared chain.
	 *
	 * @return array<string,mixed>
	 */
	private function chain(): array {
		$chains = ($this->purchaseOrder()['x-openregister-approval-chains'] ?? []);
		self::assertArrayHasKey('purchase-order-approval', $chains);

		return $chains['purchase-order-approval'];
	}//end chain()

	/**
	 * The chain gates draft -> approved, which carries no shillinq guard any more.
	 *
	 * @return void
	 */
	public function testTheChainGatesTheApproveTransition(): void {
		$chain   = $this->chain();
		$approve = $this->purchaseOrder()['x-openregister-lifecycle']['transitions']['approve'];

		self::assertSame('approve', $chain['transition']);
		self::assertSame('draft', $approve['from']);
		self::assertSame('approved', $approve['to']);
		self::assertArrayNotHasKey('requires', $approve, 'the in-object chain guard is retired');
		self::assertSame('advanceTransition', $chain['onApprove']);
		self::assertTrue($chain['separationOfDuties']);
	}//end testTheChainGatesTheApproveTransition()

	/**
	 * A patched `statusCode` cannot reach `approved` any way but through the chain.
	 *
	 * OpenRegister judges every update that moves the lifecycle field against the chains that
	 * name the matched transition (approval-workflow REQ-007), so a PATCH to `approved` is held
	 * by the chain, not by a role. That holds only while the one transition into `approved` is
	 * the one the chain names, and no second path or guard-free shortcut exists.
	 *
	 * @return void
	 */
	public function testNoTransitionReachesApprovedWithoutTheChain(): void {
		$order      = $this->purchaseOrder();
		$chainNames = [];
		foreach ($order['x-openregister-approval-chains'] as $chain) {
			$chainNames[] = $chain['transition'];
		}

		$intoApproved = [];
		foreach ($order['x-openregister-lifecycle']['transitions'] as $name => $transition) {
			if ($transition['to'] === 'approved') {
				$intoApproved[$name] = $transition['from'];
			}
		}

		self::assertSame(expected: ['approve' => 'draft'], actual: $intoApproved, message: 'draft -> approved is the only way into approved');
		foreach (array_keys($intoApproved) as $name) {
			self::assertContains(needle: $name, haystack: $chainNames, message: 'every transition into approved is gated by a chain');
		}

		self::assertSame(expected: 'draft', actual: $order['x-openregister-lifecycle']['initialState']);
	}//end testNoTransitionReachesApprovedWithoutTheChain()

	/**
	 * The amount field is a declared integer-cents property.
	 *
	 * @return void
	 */
	public function testTheChainRoutesOnTotalExclVatInCents(): void {
		$chain = $this->chain();
		$props = $this->purchaseOrder()['properties'];

		self::assertSame('totalExclVat', $chain['amountField']);
		self::assertSame('integer', $props['totalExclVat']['type']);
	}//end testTheChainRoutesOnTotalExclVatInCents()

	/**
	 * Three cumulative tiers at 1 cent, EUR 10.000 and EUR 50.000.
	 *
	 * @return void
	 */
	public function testTheThreeTiersAreCumulativeAndOrdered(): void {
		$chain = $this->chain();
		self::assertSame('cumulative', $chain['tiers']);

		$byAmount = [];
		foreach ($chain['approvers'] as $tier) {
			self::assertSame(1, $tier['min']);
			$byAmount[$tier['minAmount']] = $tier['role'];
		}

		self::assertSame([1 => 'teamleider', 1000000 => 'facility_manager', 5000000 => 'procurement_manager'], $byAmount);
		self::assertSame(array_keys($byAmount), array_values(array_map(static fn (array $tier): int => $tier['minAmount'], $chain['approvers'])), 'tiers must be in ascending order');
	}//end testTheThreeTiersAreCumulativeAndOrdered()

	/**
	 * Every approver role maps to a group that may read and update the order.
	 *
	 * @return void
	 */
	public function testEveryApproverRoleIsAGroupThatMayReadTheOrder(): void {
		$auth = $this->purchaseOrder()['authorization'];

		foreach ($this->chain()['approvers'] as $tier) {
			self::assertArrayHasKey($tier['role'], $auth['roles']);
			foreach ($auth['roles'][$tier['role']] as $group) {
				self::assertContains($group, $auth['read']);
				self::assertContains($group, $auth['update']);
			}
		}
	}//end testEveryApproverRoleIsAGroupThatMayReadTheOrder()

	/**
	 * The in-object chain is history, without the inert `delegated` value.
	 *
	 * @return void
	 */
	public function testTheInObjectChainIsHistory(): void {
		$approvalChain = $this->purchaseOrder()['properties']['approvalChain'];

		self::assertStringContainsString('History only', $approvalChain['description']);
		self::assertSame(['pending', 'approved', 'rejected'], $approvalChain['items']['properties']['decision']['enum']);
	}//end testTheInObjectChainIsHistory()
	/**
	 * A matched supplier invoice from EUR 10.000 waits for a controller (REQ-PAD-004).
	 *
	 * @return void
	 */
	public function testAMatchedSupplierInvoiceFromTenThousandWaitsForAController(): void {
		$fragment = json_decode((string) file_get_contents(self::FRAGMENT), true);
		$invoice  = $fragment['components']['schemas']['SupplierInvoice'];
		$chain    = $invoice['x-openregister-approval-chains']['supplier-invoice-approval'];
		$approve  = $invoice['x-openregister-lifecycle']['transitions']['approveMatched'];

		self::assertSame('approveMatched', $chain['transition']);
		self::assertSame(['matched', 'approved'], [$approve['from'], $approve['to']]);
		self::assertSame('totalInclVat', $chain['amountField']);
		self::assertSame('integer', $invoice['properties']['totalInclVat']['type']);
		self::assertSame([['role' => 'controller', 'min' => 1, 'minAmount' => 1000000]], $chain['approvers']);
		self::assertTrue($chain['separationOfDuties']);
		self::assertSame('advanceTransition', $chain['onApprove']);
		self::assertSame(['shillinq_controller'], $invoice['authorization']['roles']['controller']);
		self::assertContains('shillinq_controller', $invoice['authorization']['update']);
	}//end testAMatchedSupplierInvoiceFromTenThousandWaitsForAController()
}//end class
