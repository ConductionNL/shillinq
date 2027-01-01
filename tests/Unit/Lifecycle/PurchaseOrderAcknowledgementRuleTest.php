<?php

/**
 * Unit tests for PurchaseOrderAcknowledgementRule.
 *
 * The rule decides when an issued purchase order may be acknowledged: only
 * while it is issued and only once.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Lifecycle;

use OCA\Shillinq\Lifecycle\PurchaseOrderAcknowledgementRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * refusal() over the statuses and acknowledgement stamps an order can carry.
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
#[CoversClass(PurchaseOrderAcknowledgementRule::class)]
final class PurchaseOrderAcknowledgementRuleTest extends TestCase {

	/**
	 * An issued order that was never acknowledged may be acknowledged.
	 *
	 * @return void
	 */
	public function testAnIssuedOrderThatIsNotAcknowledgedHasNoRefusal(): void {
		$rule = new PurchaseOrderAcknowledgementRule();

		self::assertNull($rule->refusal(order: ['statusCode' => 'sent']));
		self::assertNull($rule->refusal(order: ['statusCode' => 'sent', 'acknowledgedAt' => '']));
		self::assertNull($rule->refusal(order: ['statusCode' => 'sent', 'acknowledgedAt' => "  \t"]));
	}//end testAnIssuedOrderThatIsNotAcknowledgedHasNoRefusal()

	/**
	 * An order that is not issued is refused, whatever else it carries.
	 *
	 * @param array<string,mixed> $order The purchase order.
	 *
	 * @return void
	 */
	#[DataProvider('ordersThatAreNotIssued')]
	public function testAnOrderThatIsNotIssuedIsRefused(array $order): void {
		$rule = new PurchaseOrderAcknowledgementRule();

		self::assertSame(PurchaseOrderAcknowledgementRule::REFUSAL_NOT_ISSUED, $rule->refusal(order: $order));
	}//end testAnOrderThatIsNotIssuedIsRefused()

	/**
	 * Orders whose status is not "sent".
	 *
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function ordersThatAreNotIssued(): array {
		return [
			'draft'                    => [['statusCode' => 'draft']],
			'received'                 => [['statusCode' => 'received']],
			'no status at all'         => [[]],
			'draft and acknowledged'   => [['statusCode' => 'draft', 'acknowledgedAt' => '2027-01-01T10:00:00Z']],
			'status case differs'      => [['statusCode' => 'Sent']],
		];
	}//end ordersThatAreNotIssued()

	/**
	 * An issued order that already carries an acknowledgement stamp is refused as already acknowledged.
	 *
	 * @return void
	 */
	public function testAnAlreadyAcknowledgedOrderIsRefused(): void {
		$rule = new PurchaseOrderAcknowledgementRule();

		$refusal = $rule->refusal(order: ['statusCode' => 'sent', 'acknowledgedAt' => '2027-01-01T10:00:00Z']);

		self::assertSame(PurchaseOrderAcknowledgementRule::REFUSAL_ALREADY, $refusal);
	}//end testAnAlreadyAcknowledgedOrderIsRefused()
}//end class
