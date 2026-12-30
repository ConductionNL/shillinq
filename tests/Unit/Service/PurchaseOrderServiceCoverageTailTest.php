<?php

/**
 * Coverage tail tests for PurchaseOrderService.
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Service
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

namespace OCA\Shillinq\Tests\Unit\Service;

use OCA\Shillinq\Service\PurchaseOrderService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * An approval step without a role, or with order 0, notifies nobody.
 */
#[CoversClass(\OCA\Shillinq\Service\PurchaseOrderService::class)]
final class PurchaseOrderServiceCoverageTailTest extends TestCase {

	/**
	 * An approval step without a role, or with order 0, notifies nobody.
	 *
	 * @return void
	 */
	public function testStepWithoutRoleOrOrderNotifiesNobody(): void {
		$subject = (new ReflectionClass(PurchaseOrderService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($subject, 'notifyApprovalStep');
		$this->assertFalse($method->invoke($subject, ['administrationId' => 'adm-1', 'purchaseOrderId' => 'po-1', 'poNumber' => 'PO-1'], ['role' => '', 'order' => 1]));
		$this->assertFalse($method->invoke($subject, ['administrationId' => 'adm-1', 'purchaseOrderId' => 'po-1', 'poNumber' => 'PO-1'], ['role' => 'manager', 'order' => 0]));
	}
}
