<?php

/**
 * Approving a retainer true-up stamps the approver and the date.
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
 * @spec openspec/specs/retainer-billing-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Shillinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The `approve` transition of RetainerTrueUp leaves `pending-approval` for `approved`,
 * needs `retainer:approve-true-up`, and stamps `approvedBy` with the current user and
 * `approvalDate` with the moment, the way the period close stamps `closedBy`/`closedAt`.
 *
 * @spec openspec/specs/retainer-billing-management/spec.md
 */
final class RetainerTrueUpApprovalStampTest extends TestCase {

	/**
	 * The fragment that declares RetainerTrueUp.
	 */
	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/retainer-billing-engine.json';

	/**
	 * The RetainerTrueUp schema.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$config = json_decode(json: (string) file_get_contents(filename: self::FRAGMENT), associative: true);
		self::assertIsArray(actual: $config);
		$schema = $config['components']['schemas']['RetainerTrueUp'] ?? null;
		self::assertIsArray(actual: $schema, message: 'RetainerTrueUp is not declared');

		return $schema;
	}//end schema()

	/**
	 * Approving moves a submitted true-up to approved and needs the approve permission.
	 *
	 * @return void
	 */
	public function testApproveStartsAtPendingApproval(): void {
		$approve = $this->schema()['x-openregister-lifecycle']['transitions']['approve'];

		self::assertSame(expected: 'pending-approval', actual: $approve['from']);
		self::assertSame(expected: 'approved', actual: $approve['to']);
		self::assertSame(expected: 'retainer:approve-true-up', actual: $approve['permission']);
	}//end testApproveStartsAtPendingApproval()

	/**
	 * Approving stamps approvedBy with the current user and approvalDate with now.
	 *
	 * @return void
	 */
	public function testApproveStampsTheApproverAndTheDate(): void {
		$schema  = $this->schema();
		$actions = $schema['x-openregister-lifecycle']['transitions']['approve']['actions'] ?? [];

		$stamps = [];
		foreach ($actions as $action) {
			if (($action['action'] ?? '') === 'set-fields' && ($action['trigger'] ?? '') === 'x-openregister-lifecycle-action') {
				$stamps = [...$stamps, ...($action['actionParameters'] ?? [])];
			}
		}

		self::assertSame(expected: ['approvedBy' => '@currentUser', 'approvalDate' => '@now'], actual: $stamps);
		self::assertArrayHasKey(key: 'approvedBy', array: $schema['properties']);
		self::assertSame(expected: 'date-time', actual: $schema['properties']['approvalDate']['format']);
	}//end testApproveStampsTheApproverAndTheDate()
}//end class
