<?php

/**
 * Unit tests for the reason code of a StockMove as the register declares it: a move with a standard reason code
 * validates, and one without a reason code or with an unknown one is refused (REQ-SM-007).
 *
 * @category Test
 * @package  OCA\Shillinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\Shillinq\Tests\Unit\Settings;

use OCA\Shillinq\Tests\Unit\Service\Support\RegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Validates StockMove objects against the merged register schema.
 */
class StockMoveReasonRequiredTest extends TestCase {

	/**
	 * A StockMove with every required field filled.
	 *
	 * @param array<string,mixed> $overrides Fields to replace or add.
	 *
	 * @return array<string,mixed>
	 */
	private static function move(array $overrides = []): array {
		return array_merge(
			[
				'movementNumber' => 'SM-2026-0001',
				'itemId' => 'item-1',
				'quantity' => 5,
				'unitCost' => 45.0,
				'movementType' => 'receipt',
				'movementReason' => 'normal',
				'draftedAt' => '2026-12-31T10:00:00+00:00',
				'administrationId' => 'adm-1',
				'lifecycleState' => 'draft',
			],
			$overrides
		);

	}//end move()

	/**
	 * A move with a reason code validates, so the refusals below come from the reason alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-reason-code-is-mandatory-on-post
	 */
	public function testAMoveWithAReasonCodeValidates(): void {
		$this->assertSame([], RegisterSchema::errors('StockMove', self::move()));

	}//end testAMoveWithAReasonCodeValidates()

	/**
	 * A move without a reason code, or with a null one, is refused and the refusal names the field.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-reason-code-is-mandatory-on-post
	 */
	public function testAMoveWithoutAReasonCodeIsRefused(): void {
		$missing = self::move();
		unset($missing['movementReason']);

		$errors = RegisterSchema::errors('StockMove', $missing);
		$this->assertNotSame([], $errors);
		$this->assertStringContainsString('movementReason', json_encode($errors));

		$this->assertNotSame([], RegisterSchema::errors('StockMove', self::move(['movementReason' => null])));

	}//end testAMoveWithoutAReasonCodeIsRefused()

	/**
	 * A reason code outside the standard list is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/inventory-stock-movement-ledger/spec.md#scenario-reason-code-is-mandatory-on-post
	 */
	public function testAnUnknownReasonCodeIsRefused(): void {
		$this->assertNotSame([], RegisterSchema::errors('StockMove', self::move(['movementReason' => 'because'])));

	}//end testAnUnknownReasonCodeIsRefused()
}//end class
